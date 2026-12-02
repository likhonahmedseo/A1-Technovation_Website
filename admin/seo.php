<?php
declare(strict_types=1);

require_once __DIR__ . '/../php/cms/bootstrap.php';

cms_require_login();
cms_require_role('editor');

$seoSettings = cms_seo_settings();

// ── AJAX: PageSpeed Insights proxy ──────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'pagespeed') {
    header('Content-Type: application/json; charset=utf-8');
    $url      = trim((string) ($_POST['url'] ?? ''));
    $strategy = ($_POST['strategy'] ?? 'mobile') === 'desktop' ? 'desktop' : 'mobile';
    $apiKey   = trim((string) ($seoSettings['pagespeed_api_key'] ?? ''));

    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        echo json_encode(['error' => 'Please enter a valid URL.']);
        exit;
    }

    $apiUrl = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
        . '?url=' . urlencode($url)
        . '&strategy=' . $strategy
        . '&category=performance&category=accessibility&category=best-practices&category=seo';
    if ($apiKey !== '') {
        $apiUrl .= '&key=' . urlencode($apiKey);
    }

    $ctx    = stream_context_create(['http' => ['timeout' => 45, 'ignore_errors' => true, 'user_agent' => 'CMS-SEO-Tool/2.0']]);
    $raw    = @file_get_contents($apiUrl, false, $ctx);

    if ($raw === false) {
        echo json_encode(['error' => 'Could not reach the PageSpeed API. Check server outbound access.']);
        exit;
    }

    echo $raw;
    exit;
}

// ── AJAX: Save single page meta ───────────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'save_meta') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        cms_require_csrf();
        $target          = trim((string) ($_POST['seo_target'] ?? ''));
        $metaTitle       = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDescription = trim((string) ($_POST['meta_description'] ?? ''));
        $canonicalUrl    = trim((string) ($_POST['canonical_url'] ?? ''));
        if ($target === '') { throw new InvalidArgumentException('Missing target.'); }
        [$targetType, $targetId] = array_pad(explode(':', $target, 2), 2, '');
        if ($targetType === 'post') {
            $post = cms_get_post((int) $targetId);
            if (!is_array($post)) { throw new RuntimeException('Blog post not found.'); }
            cms_db()->prepare('UPDATE blog_posts SET meta_title=:t, meta_description=:d WHERE id=:id')
                ->execute(['t' => $metaTitle, 'd' => $metaDescription, 'id' => (int) $targetId]);
            cms_set_seo_page_override(cms_blog_post_url((string) $post['slug']), [
                'meta_title' => $metaTitle, 'meta_description' => $metaDescription, 'canonical_url' => $canonicalUrl,
            ]);
        } elseif ($targetType === 'page') {
            cms_db()->prepare('UPDATE cms_pages SET meta_title=:t, meta_description=:d, canonical_url=:c WHERE id=:id')
                ->execute(['t' => $metaTitle, 'd' => $metaDescription, 'c' => $canonicalUrl, 'id' => (int) $targetId]);
            $row = cms_db()->prepare('SELECT slug, page_type FROM cms_pages WHERE id=:id LIMIT 1');
            $row->execute(['id' => (int) $targetId]);
            $pageRow = $row->fetch();
            if (is_array($pageRow)) {
                cms_set_seo_page_override(cms_page_url((string) $pageRow['slug'], (string) $pageRow['page_type']), [
                    'meta_title' => $metaTitle, 'meta_description' => $metaDescription, 'canonical_url' => $canonicalUrl,
                ]);
            }
        } elseif ($targetType === 'static') {
            $path       = rawurldecode($targetId);
            $staticPage = cms_get_static_page_admin($path);
            cms_apply_static_page_seo($path, $metaTitle, $metaDescription, $canonicalUrl);
            cms_set_seo_page_override((string) $staticPage['url'], [
                'meta_title' => $metaTitle, 'meta_description' => $metaDescription, 'canonical_url' => $canonicalUrl,
            ]);
        } else {
            throw new InvalidArgumentException('Unsupported target type.');
        }
        cms_log_activity('save_target_seo', 'seo');
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: Live Site-Wide SEO Audit ──────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'seo_audit') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $audit = cms_run_site_seo_audit();
        echo json_encode(['ok' => true, 'audit' => $audit]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: Content & Keyword Analyzer ────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'analyze_content') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $target = trim((string) ($_POST['target'] ?? ''));
        $rawHtml = (string) ($_POST['html'] ?? '');
        $focusKeyword = trim((string) ($_POST['focus_keyword'] ?? ''));

        if ($target !== '') {
            [$tType, $tId] = array_pad(explode(':', $target, 2), 2, '');
            if ($tType === 'static') {
                $p = cms_normalize_static_file_path(rawurldecode($tId));
                $abs = cms_root($p);
                if (is_file($abs)) { $rawHtml = (string) file_get_contents($abs); }
            } elseif ($tType === 'page') {
                $row = cms_db()->prepare('SELECT custom_html FROM cms_pages WHERE id=:id LIMIT 1');
                $row->execute(['id' => (int) $tId]);
                $rawHtml = (string) ($row->fetchColumn() ?: '');
            } elseif ($tType === 'post') {
                $row = cms_db()->prepare('SELECT content_html, custom_html FROM blog_posts WHERE id=:id LIMIT 1');
                $row->execute(['id' => (int) $tId]);
                $postRow = $row->fetch();
                if ($postRow) {
                    $rawHtml = (string) (($postRow['content_html'] ?? '') . "\n" . ($postRow['custom_html'] ?? ''));
                }
            }
        }

        if (trim($rawHtml) === '') {
            throw new InvalidArgumentException('Please provide HTML content or select a valid page to analyze.');
        }

        $analysis = cms_analyze_content_seo($rawHtml, $focusKeyword);
        echo json_encode(['ok' => true, 'analysis' => $analysis]);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: Ping Search Engines ───────────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'ping_engines') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        cms_require_csrf();
        $sitemapUrl = cms_url('sitemap.xml');
        $results = cms_ping_search_engines($sitemapUrl);
        cms_log_activity('ping_search_engines', 'seo');
        echo json_encode(['ok' => true, 'results' => $results, 'sitemap_url' => $sitemapUrl]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: Get Page Details for SERP / Schema Preloader ───────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_page_seo') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $target = trim((string) ($_GET['target'] ?? ''));
        if ($target === '') { throw new InvalidArgumentException('Target parameter required.'); }
        [$tType, $tId] = array_pad(explode(':', $target, 2), 2, '');

        $pageData = ['title' => '', 'meta_description' => '', 'canonical_url' => '', 'og_image' => '', 'url' => '', 'words' => 0];

        if ($tType === 'static') {
            $p = cms_normalize_static_file_path(rawurldecode($tId));
            $abs = cms_root($p);
            if (is_file($abs)) {
                $html = (string) file_get_contents($abs);
                $url = cms_url(str_ends_with($p, '.html') ? preg_replace('/\.html$/', '', $p) : $p);
                $override = cms_seo_override_for_url($url);
                $pageData['title'] = (string) ($override['meta_title'] ?: cms_static_page_title($html, $p));
                $pageData['meta_description'] = (string) ($override['meta_description'] ?: cms_static_page_meta_value($html, 'description'));
                $pageData['canonical_url'] = (string) ($override['canonical_url'] ?: cms_static_page_canonical($html, $url));
                $pageData['url'] = $url;
                $pageData['og_image'] = cms_static_page_meta_value($html, 'og:image');
                $pageData['words'] = str_word_count(strip_tags($html));
            }
        } elseif ($tType === 'page') {
            $row = cms_db()->prepare('SELECT title, slug, page_type, excerpt, meta_title, meta_description, canonical_url, og_image, custom_html FROM cms_pages WHERE id=:id LIMIT 1');
            $row->execute(['id' => (int) $tId]);
            $pg = $row->fetch();
            if ($pg) {
                $url = cms_page_url((string) $pg['slug'], (string) $pg['page_type']);
                $override = cms_seo_override_for_url($url);
                $pageData['title'] = (string) ($override['meta_title'] ?: $pg['meta_title'] ?: $pg['title']);
                $pageData['meta_description'] = (string) ($override['meta_description'] ?: $pg['meta_description'] ?: $pg['excerpt']);
                $pageData['canonical_url'] = (string) ($override['canonical_url'] ?: $pg['canonical_url'] ?: $url);
                $pageData['og_image'] = (string) ($pg['og_image'] ?? '');
                $pageData['url'] = $url;
                $pageData['words'] = str_word_count(strip_tags((string) $pg['custom_html']));
            }
        } elseif ($tType === 'post') {
            $post = cms_get_post((int) $tId);
            if ($post) {
                $url = cms_blog_post_url((string) $post['slug']);
                $override = cms_seo_override_for_url($url);
                $pageData['title'] = (string) ($override['meta_title'] ?: $post['meta_title'] ?: $post['title']);
                $pageData['meta_description'] = (string) ($override['meta_description'] ?: $post['meta_description'] ?: $post['excerpt']);
                $pageData['canonical_url'] = (string) ($override['canonical_url'] ?: $url);
                $pageData['og_image'] = (string) ($post['featured_image'] ?? '');
                $pageData['url'] = $url;
                $pageData['words'] = str_word_count(strip_tags((string) (($post['content_html'] ?? '') . ' ' . ($post['custom_html'] ?? ''))));
            }
        }

        echo json_encode(['ok' => true, 'page' => $pageData]);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

$pageTitle    = 'SEO Command Center';
$activeNav    = 'seo';
$errorMessage = '';
$redirects    = cms_get_redirects();

if (cms_is_post()) {
    try {
        cms_require_csrf();
        $action = (string) cms_post('action');

        if ($action === 'save_seo') {
            $seoSettings = [
                'default_meta_title'       => trim((string) cms_post('default_meta_title')),
                'default_meta_description' => trim((string) cms_post('default_meta_description')),
                'og_default_image'         => trim((string) cms_post('og_default_image')),
                'google_analytics_id'      => trim((string) cms_post('google_analytics_id')),
                'google_search_console'    => trim((string) cms_post('google_search_console')),
                'bing_verification'        => trim((string) cms_post('bing_verification')),
                'twitter_card_type'        => trim((string) cms_post('twitter_card_type')),
                'twitter_site'             => trim((string) cms_post('twitter_site')),
                'canonical_base_url'       => rtrim(trim((string) cms_post('canonical_base_url')), '/'),
                'schema_org_json'          => trim((string) cms_post('schema_org_json')),
                'pagespeed_api_key'        => trim((string) cms_post('pagespeed_api_key')),
                'robots_txt'               => (string) cms_post('robots_txt'),
                'maintenance_mode'         => cms_post('maintenance_mode') ? '1' : '0',
                'maintenance_message'      => trim((string) cms_post('maintenance_message')),
            ];
            cms_save_seo_settings($seoSettings);
            if (cms_post('write_robots')) {
                cms_write_robots_txt($seoSettings['robots_txt']);
            }
            cms_log_activity('save_seo_settings', 'seo');
            cms_flash_set('success', 'SEO settings saved successfully.');
            cms_redirect('admin/seo.php#tab-settings');
        }

        if ($action === 'generate_sitemap') {
            cms_write_sitemap();
            cms_log_activity('generate_sitemap', 'seo');
            cms_flash_set('success', 'sitemap.xml & human sitemap cards regenerated successfully.');
            cms_redirect('admin/seo.php#tab-sitemap');
        }

        if ($action === 'generate_llms') {
            cms_write_llms_txt();
            cms_log_activity('generate_llms_txt', 'seo');
            cms_flash_set('success', 'llms.txt regenerated successfully.');
            cms_redirect('admin/seo.php#tab-sitemap');
        }

        if ($action === 'ping_engines_post') {
            $sitemapUrl = cms_url('sitemap.xml');
            $res = cms_ping_search_engines($sitemapUrl);
            $msg = 'Search engines pinged: ';
            foreach ($res as $eng => $r) {
                $msg .= $eng . ': ' . ($r['ok'] ? 'OK (HTTP ' . $r['code'] . ')' : 'Failed') . '; ';
            }
            cms_flash_set('success', trim($msg));
            cms_redirect('admin/seo.php#tab-sitemap');
        }

        if ($action === 'bulk_add_redirects') {
            $lines = (string) cms_post('redirect_lines');
            $added = cms_bulk_add_redirects($lines);
            cms_flash_set('success', "$added redirect(s) added and synced to .htaccess.");
            cms_redirect('admin/seo.php#tab-redirects');
        }

        if ($action === 'save_robots_preset') {
            $preset = (string) cms_post('robots_preset');
            $sitemapUrl = cms_url('sitemap.xml');
            $content = "User-agent: *\nAllow: /\n\n# Sitemaps\nSitemap: " . $sitemapUrl . "\n";
            if ($preset === 'staging') {
                $content = "User-agent: *\nDisallow: /\n";
            } elseif ($preset === 'ai_friendly') {
                $content = "User-agent: *\nAllow: /\n\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: Bingbot\nAllow: /\n\nUser-agent: GPTBot\nAllow: /\n\nUser-agent: PerplexityBot\nAllow: /\n\nUser-agent: ClaudeBot\nAllow: /\n\nSitemap: " . $sitemapUrl . "\n";
            } elseif ($preset === 'block_ai') {
                $content = "User-agent: *\nAllow: /\n\n# Block AI Scrapers\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: AnthropicBot\nDisallow: /\n\nUser-agent: Claude-Web\nDisallow: /\n\nUser-agent: Bytespider\nDisallow: /\n\nSitemap: " . $sitemapUrl . "\n";
            }
            $seoSettings['robots_txt'] = $content;
            cms_save_seo_settings($seoSettings);
            cms_write_robots_txt($content);
            cms_log_activity('save_robots_preset', 'seo', null, "Preset: $preset");
            cms_flash_set('success', 'robots.txt preset applied and written to disk.');
            cms_redirect('admin/seo.php#tab-redirects');
        }

        if ($action === 'add_redirect') {
            $from = trim((string) cms_post('redirect_from'));
            $to   = trim((string) cms_post('redirect_to'));
            $code = (string) cms_post('redirect_code');
            if ($from === '' || $to === '') {
                throw new InvalidArgumentException('Both "From" and "To" are required.');
            }
            $redirects = cms_get_redirects();
            $redirects[] = [
                'from'       => $from,
                'to'         => $to,
                'code'       => in_array($code, ['301','302'], true) ? $code : '301',
                'created_at' => date('Y-m-d H:i:s'),
            ];
            cms_save_redirects($redirects);
            if (cms_post('write_htaccess')) {
                cms_write_htaccess_redirects($redirects);
            }
            cms_log_activity('add_redirect', 'seo', null, "$from -> $to");
            cms_flash_set('success', "Redirect from $from added.");
            cms_redirect('admin/seo.php#tab-redirects');
        }

        if ($action === 'delete_redirect') {
            $idx = (int) cms_post('redirect_index');
            $redirects = cms_get_redirects();
            if (isset($redirects[$idx])) {
                $deleted = $redirects[$idx];
                array_splice($redirects, $idx, 1);
                cms_save_redirects($redirects);
                if (cms_post('write_htaccess')) {
                    cms_write_htaccess_redirects($redirects);
                }
                cms_log_activity('delete_redirect', 'seo', null, ($deleted['from'] ?? '') . ' -> ' . ($deleted['to'] ?? ''));
                cms_flash_set('success', 'Redirect deleted.');
            }
            cms_redirect('admin/seo.php#tab-redirects');
        }

        if ($action === 'write_redirects_htaccess') {
            $redirects = cms_get_redirects();
            cms_write_htaccess_redirects($redirects);
            cms_log_activity('write_htaccess_redirects', 'seo');
            cms_flash_set('success', count($redirects) . ' redirect(s) written to .htaccess.');
            cms_redirect('admin/seo.php#tab-redirects');
        }

    } catch (Throwable $e) {
        $errorMessage = $e->getMessage();
    }
}

// ── Run live site-wide SEO audit ─────────────────────────────────────────────
$audit = cms_run_site_seo_audit();

// ── Prepare page dropdown options ───────────────────────────────────────────
$posts       = cms_get_posts_admin();
$staticPages = cms_get_static_pages_admin();
$pages       = cms_get_pages_admin();
$siteSettings = cms_site_settings();

$seoTargetOptions = [];

foreach ($posts as $post) {
    $url = cms_blog_post_url((string) $post['slug']);
    $override = cms_seo_override_for_url($url);
    $seoTargetOptions[] = [
        'value' => 'post:' . (int) $post['id'],
        'label' => 'Blog: ' . (string) $post['title'],
        'title' => (string) ($override['meta_title'] ?: $post['meta_title'] ?: $post['title']),
        'description' => (string) ($override['meta_description'] ?: $post['meta_description'] ?: $post['excerpt']),
        'canonical' => (string) ($override['canonical_url'] ?: $url),
        'url' => $url,
        'image' => (string) ($post['featured_image'] ?? ''),
        'group' => 'Blog Posts',
    ];
}

foreach ($staticPages as $staticPage) {
    $path = (string) ($staticPage['path'] ?? '');
    $abs = cms_root($path);
    $html = is_file($abs) ? (string) file_get_contents($abs) : '';
    $override = cms_seo_override_for_url((string) $staticPage['url']);
    $seoTargetOptions[] = [
        'value' => 'static:' . rawurlencode($path),
        'label' => 'Static: ' . (string) ($staticPage['title'] ?? $path),
        'title' => (string) ($override['meta_title'] ?: cms_static_page_title($html, $path)),
        'description' => (string) ($override['meta_description'] ?: cms_static_page_meta_value($html, 'description')),
        'canonical' => (string) ($override['canonical_url'] ?: cms_static_page_canonical($html, (string) $staticPage['url'])),
        'url' => (string) ($staticPage['url'] ?? ''),
        'image' => cms_static_page_meta_value($html, 'og:image'),
        'group' => 'Static Pages',
    ];
}

foreach ($pages as $page) {
    $url = cms_page_url((string) $page['slug'], (string) $page['page_type']);
    $override = cms_seo_override_for_url($url);
    $seoTargetOptions[] = [
        'value' => 'page:' . (int) $page['id'],
        'label' => 'CMS: ' . (string) $page['title'],
        'title' => (string) ($override['meta_title'] ?: $page['meta_title'] ?: $page['title']),
        'description' => (string) ($override['meta_description'] ?: $page['meta_description'] ?: $page['excerpt']),
        'canonical' => (string) ($override['canonical_url'] ?: $page['canonical_url'] ?: $url),
        'url' => $url,
        'image' => (string) ($page['og_image'] ?? ''),
        'group' => 'CMS Pages',
    ];
}

usort($seoTargetOptions, static fn (array $a, array $b): int => strcasecmp((string) $a['label'], (string) $b['label']));

$sitemapPath = cms_root('sitemap.xml');
$sitemapExists = is_file($sitemapPath);
$sitemapUpdated = $sitemapExists ? date('M j, Y g:i A', (int) filemtime($sitemapPath)) : '';
$sitemapUrls = $sitemapExists ? substr_count((string) file_get_contents($sitemapPath), '<url>') : 0;

$llmsPath = cms_root('llms.txt');
$llmsExists = is_file($llmsPath);
$llmsSize = $llmsExists ? (int) filesize($llmsPath) : 0;
$llmsUpdated = $llmsExists ? date('M j, Y g:i A', (int) filemtime($llmsPath)) : '';

$metaStatic = array_values(array_filter($seoTargetOptions, fn($t) => str_starts_with((string)$t['value'], 'static:')));
$metaCms    = array_values(array_filter($seoTargetOptions, fn($t) => str_starts_with((string)$t['value'], 'page:')));
$metaBlog   = array_values(array_filter($seoTargetOptions, fn($t) => str_starts_with((string)$t['value'], 'post:')));

require __DIR__ . '/includes/header.php';
?>

<!-- ── Custom Styles for Enhanced SEO Suite ──────────────────────────────── -->
<style>
/* Main Tab Navigation */
.seo-main-tabs {
  display: flex;
  gap: 6px;
  overflow-x: auto;
  border-bottom: 2px solid var(--admin-border, #d6e3f2);
  margin: 0 0 24px 0;
  padding-bottom: 2px;
  scrollbar-width: thin;
}
.seo-main-tab {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 18px;
  background: transparent;
  border: none;
  border-bottom: 3px solid transparent;
  margin-bottom: -4px;
  color: var(--admin-muted, #526380);
  font: 600 0.88rem/1.3 "Plus Jakarta Sans", "Inter", system-ui, sans-serif;
  cursor: pointer;
  white-space: nowrap;
  border-radius: 8px 8px 0 0;
  transition: all 0.18s ease;
}
.seo-main-tab:hover {
  color: var(--admin-primary, #0f6fec);
  background: rgba(15, 111, 236, 0.05);
}
.seo-main-tab.active {
  color: var(--admin-primary, #0f6fec);
  border-bottom-color: var(--admin-primary, #0f6fec);
  background: var(--admin-surface, #fff);
  box-shadow: 0 -2px 8px rgba(15, 111, 236, 0.06);
}
.seo-tab-badge {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 2px 7px;
  border-radius: 999px;
  background: var(--admin-border, #e2e8f0);
  color: var(--admin-muted, #475569);
}
.seo-main-tab.active .seo-tab-badge {
  background: rgba(15, 111, 236, 0.15);
  color: var(--admin-primary, #0f6fec);
}
.seo-tab-badge.badge-success { background: #dcfce7; color: #15803d; }
.seo-tab-badge.badge-danger  { background: #fee2e2; color: #b91c1c; }

/* Tab content panes */
.seo-tab-content { display: none; }
.seo-tab-content.active { display: block; animation: seoFadeIn 0.2s ease-in-out; }
@keyframes seoFadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }

/* Hero Score Card */
.seo-hero-card {
  display: grid;
  grid-template-columns: 240px 1fr;
  gap: 28px;
  align-items: center;
  background: linear-gradient(135deg, #060b18 0%, #0d1526 55%, #172554 100%);
  color: #f8fafc;
  border-radius: 18px;
  padding: 28px 32px;
  box-shadow: 0 10px 30px rgba(6, 11, 24, 0.25);
  margin-bottom: 24px;
}
@media (max-width: 900px) {
  .seo-hero-card { grid-template-columns: 1fr; text-align: center; }
}
.seo-score-gauge-wrap {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.seo-gauge-svg { width: 140px; height: 140px; transform: rotate(-90deg); }
.seo-gauge-bg { fill: none; stroke: rgba(255, 255, 255, 0.1); stroke-width: 10; }
.seo-gauge-meter {
  fill: none;
  stroke: url(#scoreGrad);
  stroke-width: 10;
  stroke-linecap: round;
  transition: stroke-dashoffset 1s ease-out;
}
.seo-gauge-text {
  position: absolute;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.seo-gauge-number { font-size: 2.2rem; font-weight: 800; line-height: 1; color: #fff; }
.seo-gauge-grade { font-size: 0.85rem; font-weight: 700; color: #38bdf8; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 4px; }

.seo-metrics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 12px;
}
.seo-metric-pill {
  background: rgba(255, 255, 255, 0.07);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  transition: transform 0.15s ease;
}
.seo-metric-pill:hover { transform: translateY(-2px); background: rgba(255, 255, 255, 0.1); }
.seo-metric-num { font-size: 1.35rem; font-weight: 800; line-height: 1.1; color: #fff; }
.seo-metric-lbl { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em; color: #94a3b8; font-weight: 600; }
.seo-metric-pill.pill-ok .seo-metric-num { color: #4ade80; }
.seo-metric-pill.pill-warn .seo-metric-num { color: #facc15; }
.seo-metric-pill.pill-bad .seo-metric-num { color: #f87171; }

/* Sub-filter controls */
.seo-filter-bar {
  display: flex;
  gap: 10px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 16px;
  padding: 12px 16px;
  background: var(--admin-surface, #fff);
  border: 1px solid var(--admin-border, #d6e3f2);
  border-radius: 12px;
}
.seo-search-input {
  flex: 1;
  min-width: 220px;
  padding: 8px 12px;
  border: 1px solid var(--admin-border, #d6e3f2);
  border-radius: 8px;
  font-size: 0.85rem;
  background: var(--admin-surface-2, #f8fafc);
}
.seo-btn-filter {
  padding: 6px 12px;
  border-radius: 8px;
  font-size: 0.78rem;
  font-weight: 600;
  border: 1px solid var(--admin-border, #d6e3f2);
  background: transparent;
  color: var(--admin-muted, #526380);
  cursor: pointer;
  transition: all 0.15s;
}
.seo-btn-filter:hover { background: rgba(15, 111, 236, 0.08); color: var(--admin-primary); }
.seo-btn-filter.active { background: var(--admin-primary, #0f6fec); color: #fff; border-color: var(--admin-primary, #0f6fec); }

/* SERP Previews */
.serp-google-card {
  background: #fff;
  border: 1px solid #dfe1e5;
  border-radius: 12px;
  padding: 18px 22px;
  max-width: 650px;
  font-family: Arial, sans-serif;
  box-shadow: 0 1px 6px rgba(32, 33, 36, 0.08);
}
.serp-site-info { display: flex; align-items: center; gap: 10px; margin-bottom: 6px; }
.serp-favicon { width: 22px; height: 22px; border-radius: 50%; background: #f1f3f4; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.serp-site-meta { display: flex; flex-direction: column; line-height: 1.2; }
.serp-site-title { font-size: 13px; color: #202124; font-weight: 500; }
.serp-site-url { font-size: 12px; color: #4d5156; word-break: break-all; }
.serp-link-title { font-size: 20px; line-height: 1.3; color: #1a0dab; text-decoration: none; font-weight: 400; cursor: pointer; display: block; margin-bottom: 4px; }
.serp-link-title:hover { text-decoration: underline; }
.serp-snippet { font-size: 14px; line-height: 1.58; color: #4d5156; word-break: break-word; }
.serp-stars-row { display: flex; align-items: center; gap: 4px; font-size: 13px; color: #e37400; margin-bottom: 4px; font-weight: 600; }

.serp-mobile-wrap {
  max-width: 420px;
  background: #fff;
  border-radius: 16px;
  border: 1px solid #dadce0;
  padding: 16px;
  box-shadow: 0 4px 14px rgba(0,0,0,0.06);
}

/* Headings Tree View */
.headings-tree-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.heading-tree-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 12px;
  background: var(--admin-surface-2, #f8fafc);
  border: 1px solid var(--admin-border, #e2e8f0);
  border-radius: 8px;
  font-size: 0.83rem;
}
.heading-badge {
  font-family: monospace;
  font-size: 0.72rem;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 4px;
  background: #0f172a;
  color: #38bdf8;
}
.heading-badge.tag-h1 { background: #1e3a8a; color: #93c5fd; }
.heading-badge.tag-h2 { background: #312e81; color: #c7d2fe; }
.heading-badge.tag-h3 { background: #4c1d95; color: #ddd6fe; }

/* Progress bar */
.seo-char-bar {
  height: 4px;
  border-radius: 2px;
  background: #e2e8f0;
  overflow: hidden;
  margin-top: 4px;
}
.seo-char-bar-fill {
  height: 100%;
  width: 0%;
  transition: width 0.2s, background-color 0.2s;
}
.seo-char-bar-fill.ok   { background-color: #22c55e; }
.seo-char-bar-fill.warn { background-color: #f59e0b; }
.seo-char-bar-fill.bad  { background-color: #ef4444; }

/* Density table */
.seo-density-table { width: 100%; border-collapse: collapse; font-size: 0.83rem; }
.seo-density-table th { text-align: left; padding: 6px 10px; border-bottom: 2px solid var(--admin-border); color: var(--admin-muted); font-size: 0.75rem; text-transform: uppercase; }
.seo-density-table td { padding: 8px 10px; border-bottom: 1px solid var(--admin-border); }

/* Subtabs bar for Meta Manager */
.seo-subtab-bar {
  display: flex;
  gap: 4px;
  border-bottom: 2px solid var(--admin-border);
  margin-bottom: 20px;
}
.seo-subtab {
  padding: 8px 16px;
  border: none;
  background: transparent;
  color: var(--admin-muted);
  font: 600 13px/1.3 var(--font, Inter, system-ui, sans-serif);
  cursor: pointer;
  border-bottom: 2px solid transparent;
  margin-bottom: -2px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  transition: color .15s;
}
.seo-subtab:hover { color: var(--admin-text); }
.seo-subtab.active { color: var(--admin-primary, #0f6fec); border-bottom-color: var(--admin-primary, #0f6fec); }
.seo-subtab-count {
  background: var(--badge-bg, rgba(148,163,184,.18));
  color: var(--admin-muted);
  border-radius: 999px;
  font-size: .7rem;
  font-weight: 700;
  padding: 1px 7px;
  min-width: 20px;
  text-align: center;
}
.seo-subtab.active .seo-subtab-count { background: #dbeafe; color: #0f6fec; }
.seo-meta-table-wrap { overflow-x: auto; }
.seo-meta-table {
  width: 100%;
  border-collapse: collapse;
  font-size: .85rem;
}
.seo-meta-table thead th {
  text-align: left;
  padding: 8px 10px;
  font-size: .75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .04em;
  color: var(--admin-muted);
  border-bottom: 1px solid var(--admin-border);
  white-space: nowrap;
}
.seo-meta-table tbody tr { border-bottom: 1px solid var(--admin-border); }
.seo-meta-table tbody tr:last-child { border-bottom: none; }
.seo-meta-table tbody tr:hover { background: rgba(148,163,184,.06); }
.seo-meta-table td { padding: 10px; vertical-align: top; }
.seo-page-name { width: 220px; min-width: 180px; }
.seo-page-name a { font-weight: 600; font-size: .83rem; color: var(--admin-text); text-decoration: none; }
.seo-page-name a:hover { color: var(--admin-primary); text-decoration: underline; }
.seo-td-title { width: 30%; }
.seo-td-desc { width: auto; }
.seo-td-action { width: 110px; white-space: nowrap; vertical-align: middle; }
.seo-meta-table input[type=text],
.seo-meta-table textarea {
  width: 100%;
  box-sizing: border-box;
  font-size: .82rem;
  padding: 6px 8px;
  border: 1px solid var(--admin-border);
  border-radius: 6px;
  background: var(--input-bg, transparent);
  color: var(--admin-text);
  resize: vertical;
  line-height: 1.4;
}
.seo-meta-table input[type=text]:focus,
.seo-meta-table textarea:focus { outline: none; border-color: var(--admin-primary, #0f6fec); }
.seo-char-hint { display: block; font-size: .7rem; margin-top: 3px; color: var(--admin-muted); }
.seo-char-hint.ok   { color: #22c55e; }
.seo-char-hint.warn { color: #f97316; }
.seo-row-msg { display: inline-block; margin-top: 4px; font-size: .75rem; }
.seo-row-msg.ok   { color: #22c55e; }
.seo-row-msg.err  { color: #ef4444; }
.seo-view-field { font-size: .83rem; line-height: 1.45; color: var(--admin-text); word-break: break-word; }
.seo-not-set { font-style: italic; color: var(--admin-muted); font-size: .8rem; }
.seo-edit-actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.seo-view-actions, .seo-edit-actions { white-space: nowrap; }
</style>

<section class="admin-topbar">
  <div>
    <span class="admin-kicker"><i class="fas fa-magnifying-glass-chart"></i> Enterprise SEO Suite</span>
    <h1 class="admin-page-title">SEO Command Center</h1>
    <p class="admin-page-copy">Real-time health audits, page-by-page meta manager, Google SERP &amp; social card simulator, visual Schema.org JSON-LD generator, content &amp; keyword density analyzer, sitemap indexing, and redirect engine.</p>
  </div>
  <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <button type="button" class="btn btn-secondary btn-sm" onclick="switchSeoTab('tab-audit')">
      <i class="fas fa-heart-pulse" style="color:<?= $audit['score'] >= 85 ? '#22c55e' : '#f59e0b' ?>"></i> Health Score: <strong><?= $audit['score'] ?>% (<?= $audit['grade'] ?>)</strong>
    </button>
    <a href="<?= cms_e(cms_url('sitemap.xml')) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i class="fas fa-sitemap"></i> View sitemap.xml</a>
  </div>
</section>

<?php if ($errorMessage !== ''): ?><div class="flash flash-error"><?= cms_e($errorMessage) ?></div><?php endif; ?>

<!-- ── Main Top-Level SEO Navigation Tabs ────────────────────────────────── -->
<nav class="seo-main-tabs" id="seoTabs">
  <button type="button" class="seo-main-tab active" data-tab="tab-audit">
    <i class="fas fa-heart-pulse"></i> Site Audit &amp; Health
    <span class="seo-tab-badge <?= $audit['counts']['critical_checks'] > 0 ? 'badge-danger' : 'badge-success' ?>"><?= $audit['score'] ?>%</span>
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-meta">
    <i class="fas fa-pen-to-square"></i> Page Meta Manager
    <span class="seo-tab-badge"><?= count($seoTargetOptions) ?></span>
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-serp">
    <i class="fas fa-eye"></i> Google SERP &amp; Social
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-schema">
    <i class="fas fa-code"></i> Schema.org Builder
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-content">
    <i class="fas fa-chart-simple"></i> Content &amp; Keywords
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-sitemap">
    <i class="fas fa-sitemap"></i> Sitemap &amp; Indexing
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-redirects">
    <i class="fas fa-right-left"></i> Redirects &amp; robots.txt
    <span class="seo-tab-badge"><?= count($redirects) ?></span>
  </button>
  <button type="button" class="seo-main-tab" data-tab="tab-settings">
    <i class="fas fa-gear"></i> Global Settings
  </button>
</nav>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 1: SITE-WIDE SEO HEALTH AUDIT & DIAGNOSTICS
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content active" id="tab-audit">

  <!-- SVG Gradient definition for gauge -->
  <svg width="0" height="0" style="position:absolute">
    <defs>
      <linearGradient id="scoreGrad" x1="0%" y1="0%" x2="100%" y2="100%">
        <stop offset="0%" stop-color="#2563eb" />
        <stop offset="100%" stop-color="#06b6d4" />
      </linearGradient>
    </defs>
  </svg>

  <!-- Hero Scorecard -->
  <article class="seo-hero-card">
    <div class="seo-score-gauge-wrap">
      <div style="position:relative;display:flex;align-items:center;justify-content:center">
        <?php
          $dashOffset = 377 - (377 * ($audit['score'] / 100));
        ?>
        <svg class="seo-gauge-svg" viewBox="0 0 140 140">
          <circle class="seo-gauge-bg" cx="70" cy="70" r="60"></circle>
          <circle class="seo-gauge-meter" cx="70" cy="70" r="60" stroke-dasharray="377" stroke-dashoffset="<?= $dashOffset ?>" id="auditGaugeMeter"></circle>
        </svg>
        <div class="seo-gauge-text">
          <span class="seo-gauge-number" id="auditScoreNum"><?= $audit['score'] ?>%</span>
          <span class="seo-gauge-grade" id="auditGradeNum">Grade <?= $audit['grade'] ?></span>
        </div>
      </div>
      <p style="margin:8px 0 0;font-size:0.75rem;color:#94a3b8;text-align:center">Overall Site Health</p>
    </div>

    <div>
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px">
        <div>
          <h2 style="margin:0 0 4px;font-size:1.35rem;font-weight:700">Automated Site SEO Audit</h2>
          <p style="margin:0;font-size:0.85rem;color:#cbd5e1">Scanned <strong><?= $audit['counts']['total_pages'] ?></strong> pages &amp; posts across the entire website project.</p>
        </div>
        <div style="display:flex;gap:8px">
          <button type="button" class="btn btn-secondary btn-sm" id="btn-rerun-audit" style="color:#fff;border-color:rgba(255,255,255,0.2)">
            <i class="fas fa-arrows-rotate"></i> Re-run Audit
          </button>
          <button type="button" class="btn btn-secondary btn-sm" id="btn-export-audit-csv" style="color:#fff;border-color:rgba(255,255,255,0.2)">
            <i class="fas fa-file-csv"></i> Export CSV
          </button>
        </div>
      </div>

      <div class="seo-metrics-grid">
        <div class="seo-metric-pill pill-ok">
          <span class="seo-metric-num"><?= $audit['counts']['passed_checks'] ?></span>
          <span class="seo-metric-lbl">Checks Passed</span>
        </div>
        <div class="seo-metric-pill <?= $audit['counts']['critical_checks'] > 0 ? 'pill-bad' : 'pill-ok' ?>">
          <span class="seo-metric-num"><?= $audit['counts']['critical_checks'] ?></span>
          <span class="seo-metric-lbl">Critical Errors</span>
        </div>
        <div class="seo-metric-pill <?= $audit['counts']['warning_checks'] > 0 ? 'pill-warn' : 'pill-ok' ?>">
          <span class="seo-metric-num"><?= $audit['counts']['warning_checks'] ?></span>
          <span class="seo-metric-lbl">Warnings</span>
        </div>
        <div class="seo-metric-pill">
          <span class="seo-metric-num"><?= $audit['counts']['missing_desc'] ?></span>
          <span class="seo-metric-lbl">Missing Meta</span>
        </div>
        <div class="seo-metric-pill">
          <span class="seo-metric-num"><?= $audit['counts']['missing_alt'] ?></span>
          <span class="seo-metric-lbl">Missing Alt Imgs</span>
        </div>
        <div class="seo-metric-pill">
          <span class="seo-metric-num"><?= number_format($audit['counts']['total_words']) ?></span>
          <span class="seo-metric-lbl">Total Words</span>
        </div>
      </div>
    </div>
  </article>

  <!-- Filter & Search Controls -->
  <div class="seo-filter-bar">
    <input type="text" class="seo-search-input" id="auditSearchInput" placeholder="🔍 Search page title, URL route, or issue type..." />
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button type="button" class="seo-btn-filter active" data-audit-filter="all">All Pages (<?= count($audit['pages']) ?>)</button>
      <button type="button" class="seo-btn-filter" data-audit-filter="issues">Has Issues Only</button>
      <button type="button" class="seo-btn-filter" data-audit-filter="bad">Critical (<?= $audit['counts']['critical_checks'] ?>)</button>
      <button type="button" class="seo-btn-filter" data-audit-filter="warn">Warnings (<?= $audit['counts']['warning_checks'] ?>)</button>
      <button type="button" class="seo-btn-filter" data-audit-filter="ok">Optimized</button>
    </div>
  </div>

  <!-- Audit Table -->
  <article class="admin-card">
    <div class="table-wrap" style="overflow-x:auto">
      <table class="admin-table" style="width:100%;min-width:760px" id="auditTable">
        <thead>
          <tr>
            <th style="width:28%">Page / Title</th>
            <th style="width:18%">URL Route</th>
            <th style="width:90px">Words</th>
            <th>SEO Health &amp; Diagnostic Issues</th>
            <th style="width:120px;text-align:right">Actions</th>
          </tr>
        </thead>
        <tbody id="auditTableBody">
          <?php foreach ($audit['pages'] as $p): ?>
            <tr class="audit-row" data-status="<?= cms_e($p['status']) ?>" data-type="<?= cms_e($p['type']) ?>" data-title="<?= cms_e(strtolower($p['title'])) ?>" data-url="<?= cms_e(strtolower($p['url'])) ?>">
              <td>
                <div style="display:flex;align-items:center;gap:6px">
                  <span class="status-badge <?= $p['status'] === 'ok' ? 'status-published' : ($p['status'] === 'bad' ? 'status-danger' : 'status-draft') ?>" style="font-size:0.65rem">
                    <?= $p['status'] === 'ok' ? 'PASS' : ($p['status'] === 'bad' ? 'ERROR' : 'WARN') ?>
                  </span>
                  <strong style="font-size:0.86rem"><?= cms_e($p['title'] !== '' ? $p['title'] : 'Untitled') ?></strong>
                </div>
                <div style="font-size:0.75rem;color:var(--admin-muted);margin-top:2px">
                  <span style="text-transform:uppercase;font-weight:700"><?= cms_e($p['type']) ?></span>
                  <?php if ($p['h1_count'] > 0): ?> · H1: <?= cms_e(mb_strimwidth($p['h1_text'], 0, 40, '…')) ?><?php endif; ?>
                </div>
              </td>
              <td>
                <a href="<?= cms_e($p['url']) ?>" target="_blank" rel="noopener" style="font-size:0.8rem;color:var(--admin-primary);word-break:break-all">
                  <?= cms_e(parse_url($p['url'], PHP_URL_PATH) ?: '/') ?> <i class="fas fa-arrow-up-right-from-square" style="font-size:0.7rem"></i>
                </a>
              </td>
              <td style="font-size:0.82rem;font-weight:600">
                <?= number_format($p['words']) ?>
              </td>
              <td>
                <?php if (empty($p['issues'])): ?>
                  <span style="color:#16a34a;font-size:0.8rem;font-weight:600"><i class="fas fa-circle-check"></i> All primary on-page checks passed</span>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:4px">
                    <?php foreach ($p['issues'] as $iss): ?>
                      <div style="font-size:0.78rem;display:flex;align-items:center;gap:6px">
                        <?php if ($iss['severity'] === 'bad'): ?>
                          <i class="fas fa-circle-xmark" style="color:#dc2626"></i>
                          <span style="color:#b91c1c;font-weight:600"><?= cms_e($iss['msg']) ?></span>
                        <?php elseif ($iss['severity'] === 'warn'): ?>
                          <i class="fas fa-triangle-exclamation" style="color:#f59e0b"></i>
                          <span style="color:#b45309"><?= cms_e($iss['msg']) ?></span>
                        <?php else: ?>
                          <i class="fas fa-circle-info" style="color:#3b82f6"></i>
                          <span style="color:#1d4ed8"><?= cms_e($iss['msg']) ?></span>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td style="text-align:right">
                <div style="display:flex;gap:6px;justify-content:flex-end">
                  <button type="button" class="btn btn-secondary btn-sm" onclick="jumpToMetaEdit('<?= cms_e($p['edit_target']) ?>')" title="Edit Meta">
                    <i class="fas fa-pen"></i> Fix
                  </button>
                  <a href="<?= cms_e($p['edit_href']) ?>" class="btn btn-secondary btn-sm" title="Edit source page">
                    <i class="fas fa-file-code"></i>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 2: PAGE META MANAGER (Instant Inline AJAX Editor)
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-meta">
  <article class="admin-card" id="page-seo">
    <div class="toolbar" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
      <div>
        <h3 style="margin:0 0 4px"><i class="fas fa-pen-to-square"></i> Page Meta Manager</h3>
        <p class="helper-text" style="margin:0">Fine-tune SEO title, meta description, and canonical URL for every static page, CMS landing page, and blog post. Saves instantly via AJAX without reloading.</p>
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <input type="text" id="metaFilterInput" class="seo-search-input" style="width:240px" placeholder="Filter meta table..." />
      </div>
    </div>

    <div class="seo-subtab-bar">
      <button class="seo-subtab active" data-panel="seo-panel-static">
        <i class="fas fa-file-code"></i> Static Pages <span class="seo-subtab-count"><?= count($metaStatic) ?></span>
      </button>
      <button class="seo-subtab" data-panel="seo-panel-cms">
        <i class="fas fa-pager"></i> CMS Pages <span class="seo-subtab-count"><?= count($metaCms) ?></span>
      </button>
      <button class="seo-subtab" data-panel="seo-panel-blog">
        <i class="fas fa-newspaper"></i> Blog Posts <span class="seo-subtab-count"><?= count($metaBlog) ?></span>
      </button>
    </div>

    <?php
    $seoRowHtml = static function (array $t, string $namePrefix = ''): string {
        $val         = cms_e((string) $t['value']);
        $rawLabel    = (string) $t['label'];
        $label       = cms_e($namePrefix !== '' && str_starts_with($rawLabel, $namePrefix) ? substr($rawLabel, strlen($namePrefix)) : $rawLabel);
        $title       = cms_e((string) $t['title']);
        $desc        = cms_e((string) $t['description']);
        $url         = cms_e((string) ($t['url'] ?? ''));
        $titleLen    = mb_strlen((string) $t['title']);
        $descLen     = mb_strlen((string) $t['description']);
        $titleStatus = $titleLen === 0 ? 'seo-not-set' : ($titleLen >= 30 && $titleLen <= 60 ? 'ok' : 'warn');
        $descStatus  = $descLen === 0  ? 'seo-not-set' : ($descLen >= 120 && $descLen <= 160 ? 'ok' : 'warn');

        $out = '<tr class="seo-meta-row" data-target="' . $val . '" data-search="' . strtolower($label . ' ' . $title . ' ' . $desc) . '">';
        $out .= '<td class="seo-page-name">';
        $out .= '<a href="' . $url . '" target="_blank" rel="noopener">' . $label . '</a>';
        $out .= '</td>';

        // Title column
        $out .= '<td class="seo-td-title">';
        $out .= '<div class="seo-view-field seo-view-title ' . ($titleLen === 0 ? 'seo-not-set' : '') . '">' . ($title !== '' ? $title : '<em>Not set</em>') . '</div>';
        $out .= '<div class="seo-edit-field" style="display:none">';
        $out .= '<input type="text" class="seo-title-input" value="' . $title . '" maxlength="70" placeholder="Page meta title (50–60 chars)" />';
        $out .= '<span class="seo-char-hint title-hint ' . $titleStatus . '">' . $titleLen . ' / 60 chars</span>';
        $out .= '</div>';
        $out .= '</td>';

        // Description column
        $out .= '<td class="seo-td-desc">';
        $out .= '<div class="seo-view-field seo-view-desc ' . ($descLen === 0 ? 'seo-not-set' : '') . '">' . ($desc !== '' ? $desc : '<em>Not set</em>') . '</div>';
        $out .= '<div class="seo-edit-field" style="display:none">';
        $out .= '<textarea class="seo-desc-input" rows="2" maxlength="200" placeholder="Page meta description (120–160 chars)">' . $desc . '</textarea>';
        $out .= '<span class="seo-char-hint desc-hint ' . $descStatus . '">' . $descLen . ' / 160 chars</span>';
        $out .= '</div>';
        $out .= '</td>';

        // Actions column
        $out .= '<td class="seo-td-action">';
        $out .= '<div class="seo-view-actions">';
        $out .= '<button type="button" class="btn btn-secondary btn-sm seo-edit-btn"><i class="fas fa-pen"></i> Edit</button>';
        $out .= '</div>';
        $out .= '<div class="seo-edit-actions" style="display:none">';
        $out .= '<button type="button" class="btn btn-primary btn-sm seo-save-btn"><i class="fas fa-floppy-disk"></i> Save</button>';
        $out .= '<button type="button" class="btn btn-secondary btn-sm seo-cancel-btn">Cancel</button>';
        $out .= '<span class="seo-row-msg"></span>';
        $out .= '</div>';
        $out .= '</td>';

        $out .= '</tr>';
        return $out;
    };

    $renderPanel = static function (array $items, string $panelId, string $panelTitle, string $namePrefix, bool $isSubsequent) use ($seoRowHtml): void {
        echo '<div class="seo-tab-panel" id="' . $panelId . '"' . ($isSubsequent ? ' style="display:none"' : '') . '>';
        if (count($items) === 0) {
            echo '<p class="muted" style="padding:16px 0">No ' . strtolower($panelTitle) . ' found.</p>';
        } else {
            echo '<div class="seo-meta-table-wrap"><table class="seo-meta-table"><thead><tr>';
            echo '<th class="seo-page-name">Page</th>';
            echo '<th class="seo-td-title">Meta Title</th>';
            echo '<th class="seo-td-desc">Meta Description</th>';
            echo '<th class="seo-td-action">Action</th>';
            echo '</tr></thead><tbody>';
            foreach ($items as $t) {
                echo $seoRowHtml($t, $namePrefix);
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';
    };

    $renderPanel($metaStatic, 'seo-panel-static', 'Static Pages', 'Static: ', false);
    $renderPanel($metaCms,    'seo-panel-cms',    'CMS Pages',    'CMS: ',    true);
    $renderPanel($metaBlog,   'seo-panel-blog',   'Blog Posts',   'Blog: ',   true);
    ?>
  </article>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 3: GOOGLE SERP & SOCIAL SHARING SIMULATOR
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-serp">
  <article class="admin-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px">
      <div>
        <h3 style="margin:0 0 4px"><i class="fas fa-eye"></i> Google SERP &amp; Social Card Simulator</h3>
        <p class="helper-text" style="margin:0">Preview how your search snippet renders on Google Desktop and Mobile search, and verify how it looks when shared on Facebook, LinkedIn, and Twitter/X.</p>
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <label for="serp_preload_select" style="font-size:0.82rem;font-weight:600;color:var(--admin-muted)">Load from page:</label>
        <select id="serp_preload_select" style="padding:6px 10px;border-radius:8px;border:1px solid var(--admin-border);font-size:0.83rem;max-width:260px">
          <option value="">— Choose a page to load —</option>
          <?php foreach ($seoTargetOptions as $opt): ?>
            <option value="<?= cms_e($opt['value']) ?>"
              data-title="<?= cms_e($opt['title']) ?>"
              data-desc="<?= cms_e($opt['description']) ?>"
              data-url="<?= cms_e($opt['url']) ?>"
              data-image="<?= cms_e($opt['image']) ?>">
              <?= cms_e($opt['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:28px">
      <!-- Form inputs -->
      <div>
        <div class="field" style="margin-bottom:14px">
          <label for="serp_in_title">Search Result Title <span class="muted" style="font-weight:400;font-size:0.75rem">(50–60 chars)</span></label>
          <input type="text" id="serp_in_title" value="<?= cms_e((string) ($seoSettings['default_meta_title'] ?: 'A1 Technovation — Digital Marketing & SEO Agency')) ?>" placeholder="Page title..." />
          <div class="seo-char-bar"><div class="seo-char-bar-fill ok" id="serp_title_bar" style="width:65%"></div></div>
          <span class="seo-char-hint ok" id="serp_title_hint">0 / 60 chars</span>
        </div>

        <div class="field" style="margin-bottom:14px">
          <label for="serp_in_desc">Meta Description <span class="muted" style="font-weight:400;font-size:0.75rem">(120–160 chars)</span></label>
          <textarea id="serp_in_desc" rows="3" placeholder="Meta description snippet..."><?= cms_e((string) ($seoSettings['default_meta_description'] ?: 'High-performance digital marketing, technical SEO, and conversion-focused web design.')) ?></textarea>
          <div class="seo-char-bar"><div class="seo-char-bar-fill ok" id="serp_desc_bar" style="width:75%"></div></div>
          <span class="seo-char-hint ok" id="serp_desc_hint">0 / 160 chars</span>
        </div>

        <div class="form-grid two-col" style="gap:12px;margin-bottom:14px">
          <div class="field" style="margin:0">
            <label for="serp_in_url">Target URL</label>
            <input type="url" id="serp_in_url" value="https://a1technovation.com/pages/services-technical-seo" />
          </div>
          <div class="field" style="margin:0">
            <label for="serp_in_image">OG / Social Image URL</label>
            <input type="url" id="serp_in_image" value="<?= cms_e((string) $seoSettings['og_default_image']) ?>" placeholder="https://..." />
          </div>
        </div>

        <div class="form-grid two-col" style="gap:12px;margin-bottom:14px">
          <div class="field" style="margin:0">
            <label for="serp_in_stars">Rich Rating Stars</label>
            <select id="serp_in_stars">
              <option value="5.0">5.0 ★★★★★ (High rating)</option>
              <option value="4.9">4.9 ★★★★★</option>
              <option value="4.8">4.8 ★★★★☆</option>
              <option value="none">None (Standard snippet)</option>
            </select>
          </div>
          <div class="field" style="margin:0">
            <label for="serp_in_reviews">Review Count</label>
            <input type="number" id="serp_in_reviews" value="89" min="1" max="9999" />
          </div>
        </div>
      </div>

      <!-- Live Previews -->
      <div>
        <!-- Format Switcher -->
        <div style="display:flex;gap:6px;border-bottom:1px solid var(--admin-border);padding-bottom:10px;margin-bottom:16px">
          <button type="button" class="seo-btn-filter active" id="btn-show-serp-desktop" onclick="switchPreviewMode('google-desktop')"><i class="fab fa-google"></i> Google Desktop</button>
          <button type="button" class="seo-btn-filter" id="btn-show-serp-mobile" onclick="switchPreviewMode('google-mobile')"><i class="fas fa-mobile-screen"></i> Google Mobile</button>
          <button type="button" class="seo-btn-filter" id="btn-show-serp-fb" onclick="switchPreviewMode('facebook')"><i class="fab fa-facebook"></i> Facebook / LinkedIn</button>
          <button type="button" class="seo-btn-filter" id="btn-show-serp-tw" onclick="switchPreviewMode('twitter')"><i class="fab fa-x-twitter"></i> Twitter / X</button>
        </div>

        <!-- Google Desktop Preview -->
        <div id="preview-google-desktop">
          <div class="serp-google-card">
            <div class="serp-site-info">
              <div class="serp-favicon"><i class="fas fa-globe" style="color:#0f6fec;font-size:12px"></i></div>
              <div class="serp-site-meta">
                <span class="serp-site-title">A1 Technovation</span>
                <span class="serp-site-url" id="serp_mock_breadcrumbs">https://a1technovation.com › pages › services-technical-seo</span>
              </div>
            </div>
            <a href="javascript:void(0)" class="serp-link-title" id="serp_mock_title">Technical SEO Services and Support — A1 Technovation</a>
            <div class="serp-stars-row" id="serp_mock_stars">
              <span>Rating: 5.0</span>
              <span>★★★★★</span>
              <span style="color:#70757a;font-weight:400" id="serp_mock_reviews">(89 reviews)</span>
            </div>
            <p class="serp-snippet" id="serp_mock_desc">Review A1 Technovation's technical SEO services for audit scope, developer handoff, implementation support, and validation of agreed website changes.</p>
          </div>
        </div>

        <!-- Google Mobile Preview -->
        <div id="preview-google-mobile" style="display:none">
          <div class="serp-mobile-wrap">
            <div class="serp-site-info" style="margin-bottom:8px">
              <div class="serp-favicon"><i class="fas fa-globe" style="color:#0f6fec;font-size:12px"></i></div>
              <div class="serp-site-meta">
                <span class="serp-site-title" style="font-size:12px">A1 Technovation</span>
                <span class="serp-site-url" style="font-size:11px" id="serp_mock_breadcrumbs_mobile">a1technovation.com</span>
              </div>
            </div>
            <div style="font-size:17px;font-weight:500;color:#1a0dab;line-height:1.3;margin-bottom:6px" id="serp_mock_title_mobile">Technical SEO Services and Support</div>
            <div class="serp-stars-row" id="serp_mock_stars_mobile" style="font-size:12px">
              <span>Rating: 5.0 ★★★★★ (89)</span>
            </div>
            <p style="font-size:13px;line-height:1.45;color:#4d5156;margin:0" id="serp_mock_desc_mobile">Review A1 Technovation's technical SEO services for audit scope, developer handoff, implementation support, and validation.</p>
          </div>
        </div>

        <!-- Facebook Preview -->
        <div id="preview-facebook" style="display:none">
          <div style="border-radius:10px;overflow:hidden;border:1px solid #3a4250;max-width:480px;background:#1c1e21;color:#e4e6eb;font-family:Helvetica,Arial,sans-serif">
            <div id="fb_mock_img_wrap" style="height:230px;background:#242526;display:flex;align-items:center;justify-content:center;overflow:hidden">
              <span style="color:#9ca3af;font-size:13px"><i class="fas fa-image"></i> No image provided</span>
            </div>
            <div style="padding:12px 16px">
              <span style="color:#b0b3b8;font-size:11px;text-transform:uppercase;letter-spacing:0.04em" id="fb_mock_domain">a1technovation.com</span>
              <p style="font-size:15px;font-weight:700;margin:4px 0;line-height:1.25" id="fb_mock_title">Title</p>
              <p style="color:#b0b3b8;font-size:13px;margin:0;line-height:1.4" id="fb_mock_desc">Description</p>
            </div>
          </div>
        </div>

        <!-- Twitter Preview -->
        <div id="preview-twitter" style="display:none">
          <div style="border-radius:16px;overflow:hidden;border:1px solid #2f3336;max-width:480px;background:#000;color:#e7e9ea;font-family:-apple-system,system-ui,sans-serif">
            <div id="tw_mock_img_wrap" style="height:220px;background:#16181c;display:flex;align-items:center;justify-content:center;overflow:hidden">
              <span style="color:#71767b;font-size:13px"><i class="fas fa-image"></i> No image provided</span>
            </div>
            <div style="padding:12px 14px">
              <p style="font-size:14px;font-weight:700;margin:0 0 4px" id="tw_mock_title">Title</p>
              <p style="color:#71767b;font-size:13px;margin:0 0 6px;line-height:1.4" id="tw_mock_desc">Description</p>
              <span style="color:#71767b;font-size:12px" id="tw_mock_domain"><i class="fas fa-link"></i> a1technovation.com</span>
            </div>
          </div>
        </div>

      </div>
    </div>
  </article>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 4: INTERACTIVE SCHEMA.ORG VISUAL BUILDER
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-schema">
  <article class="admin-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px">
      <div>
        <h3 style="margin:0 0 4px"><i class="fas fa-code"></i> Visual Schema.org JSON-LD Generator</h3>
        <p class="helper-text" style="margin:0">Create Google-compliant structured data for rich snippets without writing JSON syntax manually. Fill out the fields below to generate valid schema in real-time.</p>
      </div>
      <div style="display:flex;gap:8px">
        <select id="schema_type_picker" style="padding:6px 12px;border-radius:8px;border:1px solid var(--admin-border);font-weight:600;font-size:0.85rem">
          <option value="Service">Service Schema</option>
          <option value="FAQPage">FAQPage Schema (Repeater)</option>
          <option value="LocalBusiness">LocalBusiness / Agency</option>
          <option value="Article">Article / BlogPost</option>
          <option value="BreadcrumbList">BreadcrumbList</option>
          <option value="Product">Product / Gig Offer</option>
        </select>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:24px">
      <!-- Builder inputs column -->
      <div id="schema-builder-fields">
        <!-- Form fields will render dynamically by JS based on selected schema type -->
      </div>

      <!-- Generated JSON-LD Preview column -->
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
          <label style="font-weight:700;font-size:0.83rem"><i class="fas fa-file-code"></i> Generated JSON-LD Output</label>
          <span class="status-badge status-published" id="schema_syntax_badge">Valid JSON</span>
        </div>
        <textarea id="schema_generated_output" rows="18" style="width:100%;font-family:monospace;font-size:0.8rem;background:#060b18;color:#38bdf8;border-radius:10px;padding:12px;line-height:1.4" readonly></textarea>
        
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
          <button type="button" class="btn btn-primary btn-sm" id="btn-copy-schema">
            <i class="fas fa-copy"></i> Copy JSON-LD
          </button>
          <button type="button" class="btn btn-secondary btn-sm" id="btn-append-global-schema">
            <i class="fas fa-arrow-down-to-line"></i> Append to Global Schema
          </button>
          <button type="button" class="btn btn-secondary btn-sm" id="btn-test-rich-results">
            <i class="fab fa-google"></i> Test on Google Rich Results
          </button>
        </div>
      </div>
    </div>
  </article>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 5: CONTENT QUALITY & KEYWORD DENSITY ANALYZER
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-content">
  <article class="admin-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px">
      <div>
        <h3 style="margin:0 0 4px"><i class="fas fa-chart-simple"></i> On-Page Content &amp; Keyword Density Analyzer</h3>
        <p class="helper-text" style="margin:0">Analyze content readability score, heading hierarchy (H1–H4), and 1-word / 2-word keyword density on any page.</p>
      </div>
    </div>

    <div class="form-grid two-col" style="gap:16px;margin-bottom:20px">
      <div class="field" style="margin:0">
        <label for="analyzer_page_select">Select a Page to Inspect</label>
        <select id="analyzer_page_select">
          <option value="">— Choose a page from site —</option>
          <?php foreach ($seoTargetOptions as $opt): ?>
            <option value="<?= cms_e($opt['value']) ?>"><?= cms_e($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="analyzer_focus_kw">Target Focus Keyword <span class="muted" style="font-weight:400">(optional)</span></label>
        <div style="display:flex;gap:8px">
          <input type="text" id="analyzer_focus_kw" placeholder="e.g. technical seo services" />
          <button type="button" class="btn btn-primary" id="btn-run-analyzer"><i class="fas fa-magnifying-glass"></i> Analyze</button>
        </div>
      </div>
    </div>

    <!-- Analyzer Loading state -->
    <div id="analyzer_loading" style="display:none;text-align:center;padding:32px 0">
      <i class="fas fa-spinner fa-spin fa-2x" style="color:var(--admin-primary);margin-bottom:8px"></i>
      <p style="margin:0;color:var(--admin-muted)">Parsing DOM, measuring readability and computing n-gram frequencies…</p>
    </div>

    <!-- Analyzer Results Wrap -->
    <div id="analyzer_results" style="display:none">
      <!-- Quick score pills -->
      <div class="seo-metrics-grid" style="margin-bottom:20px" id="analyzer_metrics">
        <!-- Rendered by JS -->
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">
        <!-- Headings Structure -->
        <div style="background:var(--admin-surface-2);border:1px solid var(--admin-border);border-radius:12px;padding:18px">
          <h4 style="margin:0 0 12px;font-size:0.95rem;display:flex;align-items:center;gap:8px">
            <i class="fas fa-list-ol" style="color:var(--admin-primary)"></i> Heading Hierarchy Outline
          </h4>
          <div id="analyzer_heading_issues" style="margin-bottom:10px"></div>
          <ul class="headings-tree-list" id="analyzer_headings_list"></ul>
        </div>

        <!-- Keyword Density & Focus Check -->
        <div style="background:var(--admin-surface-2);border:1px solid var(--admin-border);border-radius:12px;padding:18px">
          <h4 style="margin:0 0 12px;font-size:0.95rem;display:flex;align-items:center;gap:8px">
            <i class="fas fa-key" style="color:var(--admin-primary)"></i> Keyword Frequency &amp; Density
          </h4>
          <div id="analyzer_focus_report" style="margin-bottom:12px"></div>
          <table class="seo-density-table" id="analyzer_density_table">
            <thead>
              <tr>
                <th>Keyword / Phrase</th>
                <th style="width:70px">Count</th>
                <th style="width:70px">Density</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </article>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 6: SITEMAP & INDEXING PING CENTER
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-sitemap">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px">
    
    <!-- sitemap.xml Card -->
    <article class="admin-card">
      <h3 style="margin:0 0 12px"><i class="fas fa-sitemap"></i> XML Sitemap (sitemap.xml)</h3>
      <div class="stats-grid" style="margin-bottom:16px">
        <article class="stats-card">
          <span class="admin-kicker">Status</span>
          <strong style="color:<?= $sitemapExists ? '#16a34a' : '#d97706' ?>"><?= $sitemapExists ? '✓ Generated' : '✗ Missing' ?></strong>
          <p><?= $sitemapExists ? 'sitemap.xml active on disk' : 'Not generated yet' ?></p>
        </article>
        <article class="stats-card">
          <span class="admin-kicker">Indexed URLs</span>
          <strong><?= $sitemapUrls ?></strong>
          <p><?= $sitemapUpdated ? 'Last built ' . cms_e($sitemapUpdated) : 'Never' ?></p>
        </article>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px">
        <form method="post">
          <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
          <input type="hidden" name="action" value="generate_sitemap" />
          <button type="submit" class="btn btn-primary"><i class="fas fa-arrows-rotate"></i> Regenerate sitemap.xml</button>
        </form>
        <?php if ($sitemapExists): ?>
          <a href="<?= cms_e(cms_url('sitemap.xml')) ?>" target="_blank" rel="noopener" class="btn btn-secondary"><i class="fas fa-arrow-up-right-from-square"></i> Open sitemap.xml</a>
        <?php endif; ?>
      </div>

      <!-- Search Engine Ping -->
      <div style="border-top:1px solid var(--admin-border);padding-top:16px">
        <h4 style="margin:0 0 8px;font-size:0.9rem"><i class="fas fa-satellite-dish"></i> Search Engine Indexing Ping</h4>
        <p class="helper-text" style="margin:0 0 12px">Ping Google and Bing so their crawlers immediately schedule an updated fetch of your sitemap.</p>
        <button type="button" class="btn btn-secondary btn-sm" id="btn-ping-engines">
          <i class="fas fa-paper-plane"></i> Ping Google &amp; Bing Now
        </button>
        <span id="ping-engines-status" style="margin-left:10px;font-size:0.8rem;font-weight:600"></span>
      </div>
    </article>

    <!-- llms.txt Card -->
    <article class="admin-card">
      <h3 style="margin:0 0 12px"><i class="fas fa-brain"></i> AI Discovery File (llms.txt)</h3>
      <div class="stats-grid" style="margin-bottom:16px">
        <article class="stats-card">
          <span class="admin-kicker">Status</span>
          <strong style="color:<?= $llmsExists ? '#16a34a' : '#d97706' ?>"><?= $llmsExists ? '✓ Active' : '✗ Missing' ?></strong>
          <p><?= $llmsExists ? 'llms.txt active on disk' : 'Not generated yet' ?></p>
        </article>
        <article class="stats-card">
          <span class="admin-kicker">File Size</span>
          <strong><?= $llmsExists ? number_format($llmsSize / 1024, 1) . ' KB' : '0 KB' ?></strong>
          <p><?= $llmsUpdated ? 'Last built ' . cms_e($llmsUpdated) : 'Never' ?></p>
        </article>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <form method="post">
          <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
          <input type="hidden" name="action" value="generate_llms" />
          <button type="submit" class="btn btn-primary"><i class="fas fa-arrows-rotate"></i> Regenerate llms.txt</button>
        </form>
        <?php if ($llmsExists): ?>
          <a href="<?= cms_e(cms_url('llms.txt')) ?>" target="_blank" rel="noopener" class="btn btn-secondary"><i class="fas fa-arrow-up-right-from-square"></i> Open llms.txt</a>
        <?php endif; ?>
      </div>
      <p class="helper-text" style="margin-top:14px">Indexes content hierarchy for AI systems like Perplexity, ChatGPT, Claude, and Gemini.</p>
    </article>

  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 7: REDIRECTS & ROBOTS.TXT
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-redirects">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">

    <!-- Redirect Manager -->
    <article class="admin-card">
      <h3 style="margin:0 0 16px"><i class="fas fa-right-left"></i> 301 / 302 Redirect Manager</h3>

      <?php if (count($redirects) > 0): ?>
      <div class="table-wrap" style="max-height:300px;overflow-y:auto;margin-bottom:16px;border:1px solid var(--admin-border);border-radius:8px">
        <table class="admin-table" style="width:100%">
          <thead><tr><th>From</th><th>To</th><th style="width:60px">Code</th><th style="width:40px"></th></tr></thead>
          <tbody>
            <?php foreach ($redirects as $i => $r): ?>
            <tr>
              <td><code><?= cms_e((string) ($r['from'] ?? '')) ?></code></td>
              <td><code><?= cms_e((string) ($r['to'] ?? '')) ?></code></td>
              <td><span class="status-badge status-published"><?= cms_e((string) ($r['code'] ?? '301')) ?></span></td>
              <td>
                <form method="post" onsubmit="return confirm('Delete this redirect?')">
                  <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
                  <input type="hidden" name="action" value="delete_redirect" />
                  <input type="hidden" name="redirect_index" value="<?= $i ?>" />
                  <input type="hidden" name="write_htaccess" value="1" />
                  <button type="submit" class="btn btn-danger btn-sm" style="padding:2px 6px"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <form method="post" style="margin-bottom:16px">
        <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
        <input type="hidden" name="action" value="write_redirects_htaccess" />
        <button type="submit" class="btn btn-secondary btn-sm"><i class="fas fa-file-code"></i> Sync All to .htaccess</button>
      </form>
      <?php else: ?>
        <p class="muted" style="margin-bottom:16px">No redirects active.</p>
      <?php endif; ?>

      <!-- Add Single Redirect -->
      <form method="post" class="form-grid" style="border-top:1px solid var(--admin-border);padding-top:16px">
        <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
        <input type="hidden" name="action" value="add_redirect" />
        <h4 style="margin:0 0 10px;font-size:0.9rem">Add New Redirect</h4>
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0">
            <label for="r_from">From (path)</label>
            <input id="r_from" type="text" name="redirect_from" placeholder="/old-service" required />
          </div>
          <div class="field" style="margin:0">
            <label for="r_to">To (URL or path)</label>
            <input id="r_to" type="text" name="redirect_to" placeholder="/pages/services-seo" required />
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:12px;margin-top:10px">
          <select name="redirect_code" style="max-width:140px">
            <option value="301">301 Permanent</option>
            <option value="302">302 Temporary</option>
          </select>
          <label style="display:flex;align-items:center;gap:6px;font-size:0.82rem;cursor:pointer">
            <input type="checkbox" name="write_htaccess" value="1" checked />
            Write to .htaccess immediately
          </label>
          <button type="submit" class="btn btn-primary btn-sm" style="margin-left:auto"><i class="fas fa-plus"></i> Add</button>
        </div>
      </form>

      <!-- Bulk Import Redirects -->
      <form method="post" style="border-top:1px solid var(--admin-border);padding-top:16px;margin-top:16px">
        <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
        <input type="hidden" name="action" value="bulk_add_redirects" />
        <h4 style="margin:0 0 4px;font-size:0.9rem"><i class="fas fa-file-import"></i> Bulk Import Redirects</h4>
        <p class="helper-text" style="margin:0 0 8px">Paste lines formatted as <code>/from /to [301/302]</code>.</p>
        <textarea name="redirect_lines" rows="3" placeholder="/old-seo-guide /blog/seo-guide 301&#10;/pricing /pages/contact 301" style="font-family:monospace;font-size:0.8rem"></textarea>
        <button type="submit" class="btn btn-secondary btn-sm" style="margin-top:8px"><i class="fas fa-plus-circle"></i> Import Bulk Redirects</button>
      </form>
    </article>

    <!-- robots.txt & Maintenance Mode -->
    <div>
      <article class="admin-card" style="margin-bottom:24px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
          <h3 style="margin:0"><i class="fas fa-robot"></i> robots.txt Live Editor</h3>
          <form method="post" style="display:inline-flex;gap:6px">
            <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
            <input type="hidden" name="action" value="save_robots_preset" />
            <select name="robots_preset" onchange="this.form.submit()" style="font-size:0.78rem;padding:4px 8px;border-radius:6px">
              <option value="">— Apply a Preset —</option>
              <option value="standard">Standard Production (Allow all + sitemap)</option>
              <option value="ai_friendly">AI Friendly (Allow Google, Bing, GPTBot)</option>
              <option value="block_ai">Block AI Scrapers (Disallow GPTBot, CCBot)</option>
              <option value="staging">Staging / Private (Disallow all)</option>
            </select>
          </form>
        </div>

        <form method="post">
          <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
          <input type="hidden" name="action" value="save_seo" />
          <input type="hidden" name="default_meta_title" value="<?= cms_e((string)$seoSettings['default_meta_title']) ?>" />
          <input type="hidden" name="default_meta_description" value="<?= cms_e((string)$seoSettings['default_meta_description']) ?>" />
          <input type="hidden" name="og_default_image" value="<?= cms_e((string)$seoSettings['og_default_image']) ?>" />
          <input type="hidden" name="canonical_base_url" value="<?= cms_e((string)$seoSettings['canonical_base_url']) ?>" />
          <input type="hidden" name="google_analytics_id" value="<?= cms_e((string)$seoSettings['google_analytics_id']) ?>" />
          <input type="hidden" name="google_search_console" value="<?= cms_e((string)$seoSettings['google_search_console']) ?>" />
          <input type="hidden" name="bing_verification" value="<?= cms_e((string)$seoSettings['bing_verification']) ?>" />
          <input type="hidden" name="twitter_card_type" value="<?= cms_e((string)$seoSettings['twitter_card_type']) ?>" />
          <input type="hidden" name="twitter_site" value="<?= cms_e((string)$seoSettings['twitter_site']) ?>" />
          <input type="hidden" name="schema_org_json" value="<?= cms_e((string)$seoSettings['schema_org_json']) ?>" />
          <input type="hidden" name="pagespeed_api_key" value="<?= cms_e((string)$seoSettings['pagespeed_api_key']) ?>" />

          <div class="field" style="margin:0 0 10px">
            <textarea name="robots_txt" rows="7" style="font-family:monospace;font-size:0.83rem"><?= cms_e((string)$seoSettings['robots_txt']) ?></textarea>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center">
            <label style="display:flex;align-items:center;gap:6px;font-size:0.82rem;cursor:pointer">
              <input type="checkbox" name="write_robots" value="1" checked /> Write directly to disk
            </label>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-floppy-disk"></i> Save robots.txt</button>
          </div>
        </form>
      </article>

      <article class="admin-card">
        <h3 style="margin:0 0 12px"><i class="fas fa-tools"></i> Maintenance Mode</h3>
        <form method="post">
          <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
          <input type="hidden" name="action" value="save_seo" />
          <input type="hidden" name="default_meta_title" value="<?= cms_e((string)$seoSettings['default_meta_title']) ?>" />
          <input type="hidden" name="default_meta_description" value="<?= cms_e((string)$seoSettings['default_meta_description']) ?>" />
          <input type="hidden" name="og_default_image" value="<?= cms_e((string)$seoSettings['og_default_image']) ?>" />
          <input type="hidden" name="canonical_base_url" value="<?= cms_e((string)$seoSettings['canonical_base_url']) ?>" />
          <input type="hidden" name="robots_txt" value="<?= cms_e((string)$seoSettings['robots_txt']) ?>" />

          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:12px;font-weight:600">
            <input type="checkbox" name="maintenance_mode" value="1" <?= ($seoSettings['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?> />
            Enable Site Maintenance Mode
          </label>
          <div class="field" style="margin:0 0 12px">
            <label for="maintenance_msg">Visitor Message</label>
            <textarea id="maintenance_msg" name="maintenance_message" rows="2"><?= cms_e((string) ($seoSettings['maintenance_message'] ?? 'We are performing scheduled maintenance. We will be back shortly.')) ?></textarea>
          </div>
          <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-floppy-disk"></i> Save Maintenance Setting</button>
        </form>
      </article>
    </div>

  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     TAB 8: GLOBAL SETTINGS & INTEGRATIONS
══════════════════════════════════════════════════════════════════════════ -->
<div class="seo-tab-content" id="tab-settings">
  <article class="admin-card">
    <form method="post" class="form-grid">
      <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
      <input type="hidden" name="action" value="save_seo" />
      <input type="hidden" name="robots_txt" value="<?= cms_e((string)$seoSettings['robots_txt']) ?>" />
      <input type="hidden" name="maintenance_mode" value="<?= ($seoSettings['maintenance_mode'] ?? '0') === '1' ? '1' : '0' ?>" />
      <input type="hidden" name="maintenance_message" value="<?= cms_e((string)$seoSettings['maintenance_message']) ?>" />

      <h3 style="margin:0 0 16px"><i class="fas fa-tags"></i> Global Meta Tags &amp; Fallbacks</h3>
      <div class="form-grid two-col">
        <div class="field">
          <label for="g_seo_meta_title">Default Meta Title</label>
          <input id="g_seo_meta_title" type="text" name="default_meta_title" value="<?= cms_e((string) $seoSettings['default_meta_title']) ?>" placeholder="A1 Technovation — Top Digital Agency" />
        </div>
        <div class="field">
          <label for="g_seo_og_image">Default OG Image URL</label>
          <input id="g_seo_og_image" type="url" name="og_default_image" value="<?= cms_e((string) $seoSettings['og_default_image']) ?>" placeholder="https://..." />
        </div>
      </div>
      <div class="field">
        <label for="g_seo_meta_desc">Default Meta Description</label>
        <textarea id="g_seo_meta_desc" name="default_meta_description" rows="2"><?= cms_e((string) $seoSettings['default_meta_description']) ?></textarea>
      </div>
      <div class="field">
        <label for="g_seo_canonical">Canonical Base URL</label>
        <input id="g_seo_canonical" type="url" name="canonical_base_url" value="<?= cms_e((string) $seoSettings['canonical_base_url']) ?>" placeholder="https://a1technovation.com" />
      </div>

      <h3 style="margin:20px 0 12px"><i class="fab fa-google"></i> Search Engine &amp; Webmaster Verifications</h3>
      <div class="form-grid two-col">
        <div class="field">
          <label for="g_seo_ga_id">Google Analytics 4 ID</label>
          <input id="g_seo_ga_id" type="text" name="google_analytics_id" value="<?= cms_e((string) $seoSettings['google_analytics_id']) ?>" placeholder="G-XXXXXXXXXX" />
        </div>
        <div class="field">
          <label for="g_seo_gsc">Google Search Console Verification Tag</label>
          <input id="g_seo_gsc" type="text" name="google_search_console" value="<?= cms_e((string) $seoSettings['google_search_console']) ?>" placeholder="google-site-verification=XXXXX" />
        </div>
      </div>
      <div class="form-grid two-col">
        <div class="field">
          <label for="g_seo_bing">Bing Webmaster Verification</label>
          <input id="g_seo_bing" type="text" name="bing_verification" value="<?= cms_e((string) $seoSettings['bing_verification']) ?>" placeholder="msvalidate.01=XXXXX" />
        </div>
        <div class="field">
          <label for="g_seo_tw_site">Twitter / X Site Handle</label>
          <input id="g_seo_tw_site" type="text" name="twitter_site" value="<?= cms_e((string) $seoSettings['twitter_site']) ?>" placeholder="@a1technovation" />
        </div>
      </div>

      <h3 style="margin:20px 0 12px"><i class="fas fa-gauge-high"></i> PageSpeed Insights API Key</h3>
      <div class="field">
        <input type="text" name="pagespeed_api_key" value="<?= cms_e((string) $seoSettings['pagespeed_api_key']) ?>" placeholder="AIzaSy..." />
        <p class="helper-text">Optional Google API key for higher quota when running Lighthouse audits.</p>
      </div>

      <h3 style="margin:20px 0 8px"><i class="fas fa-code"></i> Global Schema.org JSON-LD Script</h3>
      <p class="helper-text" style="margin:0 0 10px">Injected into the <code>&lt;head&gt;</code> of every page on the website.</p>
      <div class="field">
        <textarea id="seo_schema" name="schema_org_json" rows="8" style="font-family:monospace;font-size:0.82rem"><?= cms_e((string) $seoSettings['schema_org_json']) ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary" style="margin-top:12px"><i class="fas fa-floppy-disk"></i> Save Global Settings</button>
    </form>
  </article>
</div>

<!-- ── Comprehensive Client-Side Script Suite ────────────────────────────── -->
<script>
(function() {
  'use strict';

  const CSRF_TOKEN = <?= json_encode(cms_csrf_token()) ?>;

  // ── Tab Management with Hash Sync ──────────────────────────────────────────
  window.switchSeoTab = function(tabId) {
    document.querySelectorAll('.seo-main-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.tab === tabId);
    });
    document.querySelectorAll('.seo-tab-content').forEach(p => {
      p.classList.toggle('active', p.id === tabId);
    });
    if (history.replaceState) {
      history.replaceState(null, null, '#' + tabId);
    } else {
      location.hash = tabId;
    }
  };

  document.querySelectorAll('.seo-main-tab').forEach(btn => {
    btn.addEventListener('click', () => switchSeoTab(btn.dataset.tab));
  });

  // Handle URL hash on page load
  const initialHash = window.location.hash.replace('#', '');
  if (initialHash && document.getElementById(initialHash)) {
    switchSeoTab(initialHash);
  }

  // ── Jump to Meta Edit from Audit row ───────────────────────────────────────
  window.jumpToMetaEdit = function(targetKey) {
    switchSeoTab('tab-meta');
    setTimeout(() => {
      const row = document.querySelector(`.seo-meta-row[data-target="${CSS.escape(targetKey)}"]`);
      if (row) {
        // Activate parent panel
        const panel = row.closest('.seo-tab-panel');
        if (panel) {
          document.querySelectorAll('.seo-subtab').forEach(b => {
            b.classList.toggle('active', b.dataset.panel === panel.id);
          });
          document.querySelectorAll('.seo-tab-panel').forEach(p => {
            p.style.display = (p.id === panel.id) ? '' : 'none';
          });
        }
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        row.style.outline = '2px solid #2563eb';
        setTimeout(() => row.style.outline = '', 2500);
        // Trigger edit button
        const editBtn = row.querySelector('.seo-edit-btn');
        if (editBtn) editBtn.click();
      }
    }, 100);
  };

  // ── Audit Table Filtering & Search ─────────────────────────────────────────
  const auditSearchInput = document.getElementById('auditSearchInput');
  const auditFilterBtns = document.querySelectorAll('[data-audit-filter]');

  let currentAuditFilter = 'all';

  function filterAuditRows() {
    const term = (auditSearchInput?.value || '').trim().toLowerCase();
    document.querySelectorAll('.audit-row').forEach(row => {
      const status = row.dataset.status;
      const title = row.dataset.title;
      const url = row.dataset.url;
      const textMatch = term === '' || title.includes(term) || url.includes(term);

      let statusMatch = true;
      if (currentAuditFilter === 'issues') {
        statusMatch = (status === 'bad' || status === 'warn');
      } else if (currentAuditFilter === 'bad') {
        statusMatch = (status === 'bad');
      } else if (currentAuditFilter === 'warn') {
        statusMatch = (status === 'warn');
      } else if (currentAuditFilter === 'ok') {
        statusMatch = (status === 'ok');
      }

      row.style.display = (textMatch && statusMatch) ? '' : 'none';
    });
  }

  if (auditSearchInput) auditSearchInput.addEventListener('input', filterAuditRows);

  auditFilterBtns.forEach(btn => {
    btn.addEventListener('click', function() {
      auditFilterBtns.forEach(b => b.classList.remove('active'));
      this.classList.add('active');
      currentAuditFilter = this.dataset.auditFilter;
      filterAuditRows();
    });
  });

  // Export Audit CSV
  document.getElementById('btn-export-audit-csv')?.addEventListener('click', function() {
    const rows = [];
    rows.push(['Page Title', 'URL Route', 'Type', 'Word Count', 'Status', 'Issues'].join(','));
    document.querySelectorAll('.audit-row').forEach(tr => {
      const title = '"' + (tr.querySelector('strong')?.textContent || '').replace(/"/g, '""') + '"';
      const url = '"' + (tr.dataset.url || '').replace(/"/g, '""') + '"';
      const type = tr.dataset.type || '';
      const words = tr.children[2]?.textContent.trim() || '0';
      const status = tr.dataset.status || '';
      const issues = '"' + (tr.children[3]?.textContent.trim().replace(/\s+/g, ' ') || '').replace(/"/g, '""') + '"';
      rows.push([title, url, type, words, status, issues].join(','));
    });
    const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `seo_audit_${new Date().toISOString().slice(0,10)}.csv`;
    link.click();
  });

  // Re-run Audit AJAX
  document.getElementById('btn-rerun-audit')?.addEventListener('click', async function() {
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Auditing…';
    try {
      const res = await fetch('?ajax=seo_audit');
      const data = await res.json();
      if (data.ok && data.audit) {
        document.getElementById('auditScoreNum').textContent = data.audit.score + '%';
        document.getElementById('auditGradeNum').textContent = 'Grade ' + data.audit.grade;
        const meter = document.getElementById('auditGaugeMeter');
        if (meter) {
          meter.style.strokeDashoffset = 377 - (377 * (data.audit.score / 100));
        }
        location.reload();
      }
    } catch(e) {
      alert('Audit failed: ' + e.message);
    }
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-arrows-rotate"></i> Re-run Audit';
  });

  // ── Page Meta Manager Subtabs & Instant Save ───────────────────────────────
  document.querySelectorAll('.seo-subtab').forEach(btn => {
    btn.addEventListener('click', function() {
      document.querySelectorAll('.seo-subtab').forEach(b => b.classList.remove('active'));
      document.querySelectorAll('.seo-tab-panel').forEach(p => p.style.display = 'none');
      btn.classList.add('active');
      const panel = document.getElementById(btn.dataset.panel);
      if (panel) panel.style.display = '';
    });
  });

  const metaFilterInput = document.getElementById('metaFilterInput');
  if (metaFilterInput) {
    metaFilterInput.addEventListener('input', function() {
      const term = this.value.trim().toLowerCase();
      document.querySelectorAll('.seo-meta-row').forEach(row => {
        const text = row.dataset.search || '';
        row.style.display = (term === '' || text.includes(term)) ? '' : 'none';
      });
    });
  }

  function charHintUpdate(input, hint, min, max) {
    const n = input.value.length;
    hint.textContent = n + ' / ' + max + ' chars';
    hint.className = 'seo-char-hint ' + (n === 0 ? '' : (n >= min && n <= max ? 'ok' : 'warn'));
  }

  document.querySelectorAll('.seo-edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const row = btn.closest('.seo-meta-row');
      row.querySelectorAll('.seo-view-field').forEach(el => el.style.display = 'none');
      row.querySelectorAll('.seo-edit-field').forEach(el => el.style.display = '');
      row.querySelector('.seo-view-actions').style.display = 'none';
      row.querySelector('.seo-edit-actions').style.display = '';
      const tIn = row.querySelector('.seo-title-input');
      const dIn = row.querySelector('.seo-desc-input');
      const tHint = row.querySelector('.title-hint');
      const dHint = row.querySelector('.desc-hint');
      if (tIn && tHint) {
        charHintUpdate(tIn, tHint, 30, 60);
        tIn.oninput = () => charHintUpdate(tIn, tHint, 30, 60);
        tIn.focus();
      }
      if (dIn && dHint) {
        charHintUpdate(dIn, dHint, 120, 160);
        dIn.oninput = () => charHintUpdate(dIn, dHint, 120, 160);
      }
    });
  });

  document.querySelectorAll('.seo-cancel-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const row = btn.closest('.seo-meta-row');
      row.querySelectorAll('.seo-view-field').forEach(el => el.style.display = '');
      row.querySelectorAll('.seo-edit-field').forEach(el => el.style.display = 'none');
      row.querySelector('.seo-view-actions').style.display = '';
      row.querySelector('.seo-edit-actions').style.display = 'none';
    });
  });

  document.querySelectorAll('.seo-save-btn').forEach(btn => {
    btn.addEventListener('click', async function() {
      const row = btn.closest('.seo-meta-row');
      const target = row.dataset.target;
      const title = row.querySelector('.seo-title-input').value.trim();
      const desc = row.querySelector('.seo-desc-input').value.trim();
      const msg = row.querySelector('.seo-row-msg');

      btn.disabled = true;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
      msg.textContent = '';

      try {
        const fd = new FormData();
        fd.append('_token', CSRF_TOKEN);
        fd.append('seo_target', target);
        fd.append('meta_title', title);
        fd.append('meta_description', desc);
        fd.append('canonical_url', '');

        const res = await fetch('?ajax=save_meta', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok) {
          const vTitle = row.querySelector('.seo-view-title');
          const vDesc = row.querySelector('.seo-view-desc');
          vTitle.textContent = title || '';
          if (!title) vTitle.innerHTML = '<em>Not set</em>';
          vDesc.textContent = desc || '';
          if (!desc) vDesc.innerHTML = '<em>Not set</em>';
          row.querySelector('.seo-cancel-btn').click();
          msg.textContent = '✓ Saved';
          msg.style.color = '#16a34a';
          setTimeout(() => msg.textContent = '', 3000);
        } else {
          msg.textContent = data.error || 'Failed';
          msg.style.color = '#dc2626';
        }
      } catch(e) {
        msg.textContent = 'Error';
        msg.style.color = '#dc2626';
      }
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-floppy-disk"></i> Save';
    });
  });

  // ── SERP & Social Simulator ───────────────────────────────────────────────
  const serpTitleIn = document.getElementById('serp_in_title');
  const serpDescIn  = document.getElementById('serp_in_desc');
  const serpUrlIn   = document.getElementById('serp_in_url');
  const serpImgIn   = document.getElementById('serp_in_image');
  const serpStarsIn = document.getElementById('serp_in_stars');
  const serpRevIn   = document.getElementById('serp_in_reviews');

  window.switchPreviewMode = function(mode) {
    ['google-desktop','google-mobile','facebook','twitter'].forEach(m => {
      const el = document.getElementById('preview-' + m);
      if (el) el.style.display = (m === mode ? '' : 'none');
      const b = document.getElementById('btn-show-serp-' + (m.replace('google-', '')));
      if (b) b.classList.toggle('active', m === mode);
    });
  };

  function updateSerpSim() {
    const title = serpTitleIn?.value || 'Page Title';
    const desc  = serpDescIn?.value || 'Meta description text...';
    const rawUrl = serpUrlIn?.value || 'https://a1technovation.com/';
    const img   = serpImgIn?.value || '';
    const stars = serpStarsIn?.value || '5.0';
    const revs  = serpRevIn?.value || '89';

    let domain = 'a1technovation.com';
    let path = '/';
    try {
      const u = new URL(rawUrl);
      domain = u.hostname;
      path = u.pathname;
    } catch(e) {}

    const breadcrumbs = domain + ' › ' + path.replace(/^\/|\/$/g, '').split('/').join(' › ');

    // Progress bar for Title (ideal 50-60)
    const tLen = title.length;
    const tPct = Math.min(100, Math.round((tLen / 60) * 100));
    const tBar = document.getElementById('serp_title_bar');
    const tHint = document.getElementById('serp_title_hint');
    if (tBar) {
      tBar.style.width = tPct + '%';
      tBar.className = 'seo-char-bar-fill ' + (tLen >= 40 && tLen <= 60 ? 'ok' : (tLen > 60 ? 'bad' : 'warn'));
    }
    if (tHint) {
      tHint.textContent = `${tLen} / 60 chars ${tLen > 60 ? '(may truncate on Google)' : ''}`;
      tHint.className = 'seo-char-hint ' + (tLen >= 40 && tLen <= 60 ? 'ok' : 'warn');
    }

    // Progress bar for Desc (ideal 120-160)
    const dLen = desc.length;
    const dPct = Math.min(100, Math.round((dLen / 160) * 100));
    const dBar = document.getElementById('serp_desc_bar');
    const dHint = document.getElementById('serp_desc_hint');
    if (dBar) {
      dBar.style.width = dPct + '%';
      dBar.className = 'seo-char-bar-fill ' + (dLen >= 110 && dLen <= 160 ? 'ok' : (dLen > 160 ? 'bad' : 'warn'));
    }
    if (dHint) {
      dHint.textContent = `${dLen} / 160 chars`;
      dHint.className = 'seo-char-hint ' + (dLen >= 110 && dLen <= 160 ? 'ok' : 'warn');
    }

    // Google Desktop
    const mockTitle = document.getElementById('serp_mock_title');
    const mockDesc  = document.getElementById('serp_mock_desc');
    const mockBc    = document.getElementById('serp_mock_breadcrumbs');
    const mockStars = document.getElementById('serp_mock_stars');
    const mockRevs  = document.getElementById('serp_mock_reviews');
    if (mockTitle) mockTitle.textContent = title;
    if (mockDesc)  mockDesc.textContent = desc;
    if (mockBc)    mockBc.textContent = breadcrumbs;
    if (mockStars) {
      mockStars.style.display = stars === 'none' ? 'none' : 'flex';
      if (mockRevs) mockRevs.textContent = `(${revs} reviews)`;
    }

    // Google Mobile
    const mTitle = document.getElementById('serp_mock_title_mobile');
    const mDesc  = document.getElementById('serp_mock_desc_mobile');
    const mBc    = document.getElementById('serp_mock_breadcrumbs_mobile');
    const mStars = document.getElementById('serp_mock_stars_mobile');
    if (mTitle) mTitle.textContent = title;
    if (mDesc)  mDesc.textContent = desc;
    if (mBc)    mBc.textContent = domain;
    if (mStars) mStars.style.display = stars === 'none' ? 'none' : 'flex';

    // Facebook
    const fbTitle = document.getElementById('fb_mock_title');
    const fbDesc  = document.getElementById('fb_mock_desc');
    const fbDom   = document.getElementById('fb_mock_domain');
    const fbImgW  = document.getElementById('fb_mock_img_wrap');
    if (fbTitle) fbTitle.textContent = title;
    if (fbDesc)  fbDesc.textContent = desc;
    if (fbDom)   fbDom.textContent = domain;
    if (fbImgW) {
      fbImgW.innerHTML = img ? `<img src="${img}" style="width:100%;height:100%;object-fit:cover" onerror="this.parentNode.innerHTML='<span style=\\'color:#9ca3af;font-size:13px\\'>Image load error</span>'"/>` : `<span style="color:#9ca3af;font-size:13px"><i class="fas fa-image"></i> No image provided</span>`;
    }

    // Twitter
    const twTitle = document.getElementById('tw_mock_title');
    const twDesc  = document.getElementById('tw_mock_desc');
    const twDom   = document.getElementById('tw_mock_domain');
    const twImgW  = document.getElementById('tw_mock_img_wrap');
    if (twTitle) twTitle.textContent = title;
    if (twDesc)  twDesc.textContent = desc;
    if (twDom)   twDom.innerHTML = `<i class="fas fa-link"></i> ${domain}`;
    if (twImgW) {
      twImgW.innerHTML = img ? `<img src="${img}" style="width:100%;height:100%;object-fit:cover" onerror="this.parentNode.innerHTML='<span style=\\'color:#71767b;font-size:13px\\'>Image load error</span>'"/>` : `<span style="color:#71767b;font-size:13px"><i class="fas fa-image"></i> No image provided</span>`;
    }
  }

  [serpTitleIn, serpDescIn, serpUrlIn, serpImgIn, serpStarsIn, serpRevIn].forEach(input => {
    if (input) input.addEventListener('input', updateSerpSim);
  });
  updateSerpSim();

  // Load from Page in SERP
  document.getElementById('serp_preload_select')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    if (serpTitleIn) serpTitleIn.value = opt.dataset.title || '';
    if (serpDescIn)  serpDescIn.value  = opt.dataset.desc || '';
    if (serpUrlIn)   serpUrlIn.value   = opt.dataset.url || '';
    if (serpImgIn)   serpImgIn.value   = opt.dataset.image || '';
    updateSerpSim();
  });

  // ── Schema.org Visual Builder ──────────────────────────────────────────────
  const schemaTypePicker = document.getElementById('schema_type_picker');
  const schemaBuilderFields = document.getElementById('schema-builder-fields');
  const schemaOutput = document.getElementById('schema_generated_output');

  const SCHEMA_STATE = {
    Service: {
      name: 'Search Engine Optimization',
      serviceType: 'Technical & Organic SEO',
      provider: 'A1 Technovation',
      providerUrl: 'https://a1technovation.com',
      areaServed: 'Worldwide',
      description: 'Comprehensive technical SEO diagnostics, crawlability fixes, and developer implementation handoff.',
      url: 'https://a1technovation.com/pages/services-technical-seo'
    },
    FAQPage: [
      { q: 'What is technical SEO and why is it needed?', a: 'Technical SEO ensures search engine crawlers can efficiently discover, crawl, render, and index your website pages without bottlenecks or duplicate signals.' },
      { q: 'How long does a technical SEO audit take?', a: 'Our comprehensive technical audits typically take 3 to 5 business days, followed by actionable developer tickets and staging verification.' },
      { q: 'Do you implement the changes directly?', a: 'Yes, we provide agreed implementation support directly on WordPress, custom PHP, HTML/CSS, or through clear engineering specifications for your developer.' }
    ],
    LocalBusiness: {
      name: 'A1 Technovation',
      legalName: 'A1 Technovation Ltd.',
      telephone: '+880-1799-976295',
      email: 'info.a1technovation@gmail.com',
      street: 'DIT Road, Malibagh',
      city: 'Dhaka',
      country: 'BD',
      lat: '23.8103',
      lng: '90.4125',
      priceRange: '$$',
      url: 'https://a1technovation.com'
    },
    Article: {
      headline: 'Complete Technical SEO Implementation Guide',
      description: 'Step-by-step diagnostic framework for discovering and fixing crawl budget, rendering, canonical, and indexation bottlenecks.',
      author: 'Likhon Ahmed',
      datePublished: '2026-05-20',
      dateModified: '2026-11-20',
      image: 'https://a1technovation.com/assets/images/SEO-infographs.webp',
      publisher: 'A1 Technovation'
    },
    BreadcrumbList: [
      { name: 'Home', url: 'https://a1technovation.com' },
      { name: 'Services', url: 'https://a1technovation.com/pages/services' },
      { name: 'Technical SEO', url: 'https://a1technovation.com/pages/services-technical-seo' }
    ],
    Product: {
      name: 'Technical SEO Audit & Fix Package',
      description: 'Complete website diagnostic, Core Web Vitals optimization, schema validation, and developer handover.',
      brand: 'A1 Technovation',
      sku: 'A1-SEO-TECH-01',
      price: '150.00',
      currency: 'USD'
    }
  };

  function renderSchemaBuilderForm() {
    const type = schemaTypePicker?.value || 'Service';
    if (!schemaBuilderFields) return;

    if (type === 'Service') {
      const s = SCHEMA_STATE.Service;
      schemaBuilderFields.innerHTML = `
        <div class="field"><label>Service Name</label><input type="text" id="sch_srv_name" value="${s.name}"/></div>
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0"><label>Service Type</label><input type="text" id="sch_srv_type" value="${s.serviceType}"/></div>
          <div class="field" style="margin:0"><label>Provider Name</label><input type="text" id="sch_srv_prov" value="${s.provider}"/></div>
        </div>
        <div class="field" style="margin-top:10px"><label>Provider URL</label><input type="url" id="sch_srv_purl" value="${s.providerUrl}"/></div>
        <div class="field"><label>Area Served</label><input type="text" id="sch_srv_area" value="${s.areaServed}"/></div>
        <div class="field"><label>Service Description</label><textarea id="sch_srv_desc" rows="3">${s.description}</textarea></div>
        <div class="field"><label>Service Landing Page URL</label><input type="url" id="sch_srv_url" value="${s.url}"/></div>
      `;
      ['sch_srv_name','sch_srv_type','sch_srv_prov','sch_srv_purl','sch_srv_area','sch_srv_desc','sch_srv_url'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', e => {
          if (id === 'sch_srv_name') s.name = e.target.value;
          if (id === 'sch_srv_type') s.serviceType = e.target.value;
          if (id === 'sch_srv_prov') s.provider = e.target.value;
          if (id === 'sch_srv_purl') s.providerUrl = e.target.value;
          if (id === 'sch_srv_area') s.areaServed = e.target.value;
          if (id === 'sch_srv_desc') s.description = e.target.value;
          if (id === 'sch_srv_url') s.url = e.target.value;
          generateSchemaJson();
        });
      });
    } else if (type === 'FAQPage') {
      const faqs = SCHEMA_STATE.FAQPage;
      let html = `<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <strong style="font-size:0.88rem">FAQ Question &amp; Answer Items</strong>
        <button type="button" class="btn btn-secondary btn-sm" id="btn-add-faq-item"><i class="fas fa-plus"></i> Add Question</button>
      </div><div id="faq-items-list" style="display:flex;flex-direction:column;gap:12px">`;
      faqs.forEach((item, idx) => {
        html += `
          <div class="faq-row-item" style="border:1px solid var(--admin-border);padding:12px;border-radius:8px;background:var(--admin-surface-2)">
            <div style="display:flex;justify-content:space-between;margin-bottom:6px">
              <span style="font-weight:700;font-size:0.75rem;color:var(--admin-muted)">Question #${idx+1}</span>
              ${faqs.length > 1 ? `<button type="button" class="btn btn-danger btn-sm btn-del-faq" data-idx="${idx}" style="padding:2px 6px;font-size:0.7rem"><i class="fas fa-trash"></i></button>` : ''}
            </div>
            <input type="text" class="faq-q-input" data-idx="${idx}" value="${item.q}" placeholder="Question text..." style="margin-bottom:6px"/>
            <textarea class="faq-a-input" data-idx="${idx}" rows="2" placeholder="Answer text...">${item.a}</textarea>
          </div>
        `;
      });
      html += `</div>`;
      schemaBuilderFields.innerHTML = html;

      document.querySelectorAll('.faq-q-input').forEach(inp => {
        inp.addEventListener('input', e => {
          faqs[parseInt(e.target.dataset.idx, 10)].q = e.target.value;
          generateSchemaJson();
        });
      });
      document.querySelectorAll('.faq-a-input').forEach(inp => {
        inp.addEventListener('input', e => {
          faqs[parseInt(e.target.dataset.idx, 10)].a = e.target.value;
          generateSchemaJson();
        });
      });
      document.querySelectorAll('.btn-del-faq').forEach(btn => {
        btn.addEventListener('click', e => {
          const idx = parseInt(btn.dataset.idx, 10);
          faqs.splice(idx, 1);
          renderSchemaBuilderForm();
          generateSchemaJson();
        });
      });
      document.getElementById('btn-add-faq-item')?.addEventListener('click', () => {
        faqs.push({ q: 'New question?', a: 'New answer text.' });
        renderSchemaBuilderForm();
        generateSchemaJson();
      });
    } else if (type === 'LocalBusiness') {
      const b = SCHEMA_STATE.LocalBusiness;
      schemaBuilderFields.innerHTML = `
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0"><label>Business Name</label><input type="text" id="sch_lb_name" value="${b.name}"/></div>
          <div class="field" style="margin:0"><label>Legal Entity Name</label><input type="text" id="sch_lb_legal" value="${b.legalName}"/></div>
        </div>
        <div class="form-grid two-col" style="gap:10px;margin-top:10px">
          <div class="field" style="margin:0"><label>Telephone</label><input type="text" id="sch_lb_tel" value="${b.telephone}"/></div>
          <div class="field" style="margin:0"><label>Email</label><input type="email" id="sch_lb_email" value="${b.email}"/></div>
        </div>
        <div class="field" style="margin-top:10px"><label>Street Address</label><input type="text" id="sch_lb_street" value="${b.street}"/></div>
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0"><label>City</label><input type="text" id="sch_lb_city" value="${b.city}"/></div>
          <div class="field" style="margin:0"><label>Country (ISO)</label><input type="text" id="sch_lb_country" value="${b.country}"/></div>
        </div>
        <div class="form-grid two-col" style="gap:10px;margin-top:10px">
          <div class="field" style="margin:0"><label>Latitude</label><input type="text" id="sch_lb_lat" value="${b.lat}"/></div>
          <div class="field" style="margin:0"><label>Longitude</label><input type="text" id="sch_lb_lng" value="${b.lng}"/></div>
        </div>
      `;
      ['sch_lb_name','sch_lb_legal','sch_lb_tel','sch_lb_email','sch_lb_street','sch_lb_city','sch_lb_country','sch_lb_lat','sch_lb_lng'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', e => {
          if (id === 'sch_lb_name') b.name = e.target.value;
          if (id === 'sch_lb_legal') b.legalName = e.target.value;
          if (id === 'sch_lb_tel') b.telephone = e.target.value;
          if (id === 'sch_lb_email') b.email = e.target.value;
          if (id === 'sch_lb_street') b.street = e.target.value;
          if (id === 'sch_lb_city') b.city = e.target.value;
          if (id === 'sch_lb_country') b.country = e.target.value;
          if (id === 'sch_lb_lat') b.lat = e.target.value;
          if (id === 'sch_lb_lng') b.lng = e.target.value;
          generateSchemaJson();
        });
      });
    } else if (type === 'Article') {
      const a = SCHEMA_STATE.Article;
      schemaBuilderFields.innerHTML = `
        <div class="field"><label>Article Headline</label><input type="text" id="sch_art_head" value="${a.headline}"/></div>
        <div class="field"><label>Short Description</label><textarea id="sch_art_desc" rows="2">${a.description}</textarea></div>
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0"><label>Author Name</label><input type="text" id="sch_art_auth" value="${a.author}"/></div>
          <div class="field" style="margin:0"><label>Publisher Name</label><input type="text" id="sch_art_pub" value="${a.publisher}"/></div>
        </div>
        <div class="form-grid two-col" style="gap:10px;margin-top:10px">
          <div class="field" style="margin:0"><label>Date Published</label><input type="date" id="sch_art_pubd" value="${a.datePublished}"/></div>
          <div class="field" style="margin:0"><label>Date Modified</label><input type="date" id="sch_art_modd" value="${a.dateModified}"/></div>
        </div>
        <div class="field" style="margin-top:10px"><label>Featured Image URL</label><input type="url" id="sch_art_img" value="${a.image}"/></div>
      `;
      ['sch_art_head','sch_art_desc','sch_art_auth','sch_art_pub','sch_art_pubd','sch_art_modd','sch_art_img'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', e => {
          if (id === 'sch_art_head') a.headline = e.target.value;
          if (id === 'sch_art_desc') a.description = e.target.value;
          if (id === 'sch_art_auth') a.author = e.target.value;
          if (id === 'sch_art_pub') a.publisher = e.target.value;
          if (id === 'sch_art_pubd') a.datePublished = e.target.value;
          if (id === 'sch_art_modd') a.dateModified = e.target.value;
          if (id === 'sch_art_img') a.image = e.target.value;
          generateSchemaJson();
        });
      });
    } else if (type === 'BreadcrumbList') {
      const crumbs = SCHEMA_STATE.BreadcrumbList;
      let html = `<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <strong style="font-size:0.88rem">Breadcrumb Elements</strong>
        <button type="button" class="btn btn-secondary btn-sm" id="btn-add-crumb"><i class="fas fa-plus"></i> Add Crumb</button>
      </div><div id="crumbs-list" style="display:flex;flex-direction:column;gap:10px">`;
      crumbs.forEach((c, idx) => {
        html += `
          <div style="display:flex;gap:8px;align-items:center;background:var(--admin-surface-2);border:1px solid var(--admin-border);padding:8px 12px;border-radius:8px">
            <span style="font-weight:700;font-size:0.75rem;color:var(--admin-muted)">#${idx+1}</span>
            <input type="text" class="crumb-name-in" data-idx="${idx}" value="${c.name}" placeholder="Crumb label" style="flex:1"/>
            <input type="url" class="crumb-url-in" data-idx="${idx}" value="${c.url}" placeholder="URL" style="flex:1.5"/>
            ${crumbs.length > 1 ? `<button type="button" class="btn btn-danger btn-sm btn-del-crumb" data-idx="${idx}" style="padding:4px 8px"><i class="fas fa-trash"></i></button>` : ''}
          </div>
        `;
      });
      html += `</div>`;
      schemaBuilderFields.innerHTML = html;

      document.querySelectorAll('.crumb-name-in').forEach(inp => {
        inp.addEventListener('input', e => {
          crumbs[parseInt(e.target.dataset.idx, 10)].name = e.target.value;
          generateSchemaJson();
        });
      });
      document.querySelectorAll('.crumb-url-in').forEach(inp => {
        inp.addEventListener('input', e => {
          crumbs[parseInt(e.target.dataset.idx, 10)].url = e.target.value;
          generateSchemaJson();
        });
      });
      document.querySelectorAll('.btn-del-crumb').forEach(btn => {
        btn.addEventListener('click', () => {
          crumbs.splice(parseInt(btn.dataset.idx, 10), 1);
          renderSchemaBuilderForm();
          generateSchemaJson();
        });
      });
      document.getElementById('btn-add-crumb')?.addEventListener('click', () => {
        crumbs.push({ name: 'Subpage', url: 'https://a1technovation.com/pages/' });
        renderSchemaBuilderForm();
        generateSchemaJson();
      });
    } else if (type === 'Product') {
      const p = SCHEMA_STATE.Product;
      schemaBuilderFields.innerHTML = `
        <div class="field"><label>Product / Service Package Name</label><input type="text" id="sch_prd_name" value="${p.name}"/></div>
        <div class="field"><label>Description</label><textarea id="sch_prd_desc" rows="2">${p.description}</textarea></div>
        <div class="form-grid two-col" style="gap:10px">
          <div class="field" style="margin:0"><label>Brand</label><input type="text" id="sch_prd_brand" value="${p.brand}"/></div>
          <div class="field" style="margin:0"><label>SKU / ID</label><input type="text" id="sch_prd_sku" value="${p.sku}"/></div>
        </div>
        <div class="form-grid two-col" style="gap:10px;margin-top:10px">
          <div class="field" style="margin:0"><label>Price</label><input type="number" id="sch_prd_price" value="${p.price}" step="0.01"/></div>
          <div class="field" style="margin:0"><label>Currency</label><input type="text" id="sch_prd_curr" value="${p.currency}"/></div>
        </div>
      `;
      ['sch_prd_name','sch_prd_desc','sch_prd_brand','sch_prd_sku','sch_prd_price','sch_prd_curr'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', e => {
          if (id === 'sch_prd_name') p.name = e.target.value;
          if (id === 'sch_prd_desc') p.description = e.target.value;
          if (id === 'sch_prd_brand') p.brand = e.target.value;
          if (id === 'sch_prd_sku') p.sku = e.target.value;
          if (id === 'sch_prd_price') p.price = e.target.value;
          if (id === 'sch_prd_curr') p.currency = e.target.value;
          generateSchemaJson();
        });
      });
    }

    generateSchemaJson();
  }

  function generateSchemaJson() {
    const type = schemaTypePicker?.value || 'Service';
    let obj = {};

    if (type === 'Service') {
      const s = SCHEMA_STATE.Service;
      obj = {
        '@context': 'https://schema.org',
        '@type': 'Service',
        name: s.name,
        serviceType: s.serviceType,
        provider: {
          '@type': 'Organization',
          name: s.provider,
          url: s.providerUrl
        },
        areaServed: s.areaServed,
        description: s.description,
        url: s.url
      };
    } else if (type === 'FAQPage') {
      obj = {
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: SCHEMA_STATE.FAQPage.map(item => ({
          '@type': 'Question',
          name: item.q,
          acceptedAnswer: {
            '@type': 'Answer',
            text: item.a
          }
        }))
      };
    } else if (type === 'LocalBusiness') {
      const b = SCHEMA_STATE.LocalBusiness;
      obj = {
        '@context': 'https://schema.org',
        '@type': 'LocalBusiness',
        name: b.name,
        legalName: b.legalName,
        url: b.url,
        telephone: b.telephone,
        email: b.email,
        priceRange: b.priceRange,
        address: {
          '@type': 'PostalAddress',
          streetAddress: b.street,
          addressLocality: b.city,
          addressCountry: b.country
        },
        geo: {
          '@type': 'GeoCoordinates',
          latitude: parseFloat(b.lat) || 0,
          longitude: parseFloat(b.lng) || 0
        }
      };
    } else if (type === 'Article') {
      const a = SCHEMA_STATE.Article;
      obj = {
        '@context': 'https://schema.org',
        '@type': 'Article',
        headline: a.headline,
        description: a.description,
        image: a.image,
        author: {
          '@type': 'Person',
          name: a.author
        },
        publisher: {
          '@type': 'Organization',
          name: a.publisher
        },
        datePublished: a.datePublished,
        dateModified: a.dateModified
      };
    } else if (type === 'BreadcrumbList') {
      obj = {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: SCHEMA_STATE.BreadcrumbList.map((c, i) => ({
          '@type': 'ListItem',
          position: i + 1,
          name: c.name,
          item: c.url
        }))
      };
    } else if (type === 'Product') {
      const p = SCHEMA_STATE.Product;
      obj = {
        '@context': 'https://schema.org',
        '@type': 'Product',
        name: p.name,
        description: p.description,
        brand: { '@type': 'Brand', name: p.brand },
        sku: p.sku,
        offers: {
          '@type': 'Offer',
          priceCurrency: p.currency,
          price: p.price,
          availability: 'https://schema.org/InStock'
        }
      };
    }

    const scriptTag = '<script type="application/ld+json">\n' + JSON.stringify(obj, null, 2) + '\n<\/script>';
    if (schemaOutput) schemaOutput.value = scriptTag;
  }

  if (schemaTypePicker) {
    schemaTypePicker.addEventListener('change', renderSchemaBuilderForm);
    renderSchemaBuilderForm();
  }

  document.getElementById('btn-copy-schema')?.addEventListener('click', function() {
    if (!schemaOutput) return;
    navigator.clipboard.writeText(schemaOutput.value).then(() => {
      const orig = this.innerHTML;
      this.innerHTML = '<i class="fas fa-check"></i> Copied!';
      setTimeout(() => this.innerHTML = orig, 2000);
    });
  });

  document.getElementById('btn-append-global-schema')?.addEventListener('click', function() {
    const globalSchemaTA = document.getElementById('seo_schema');
    if (!globalSchemaTA || !schemaOutput) return;
    const current = globalSchemaTA.value.trim();
    if (current === '') {
      globalSchemaTA.value = schemaOutput.value;
    } else {
      globalSchemaTA.value = current + '\n\n' + schemaOutput.value;
    }
    switchSeoTab('tab-settings');
    globalSchemaTA.scrollIntoView({ behavior: 'smooth' });
    globalSchemaTA.style.outline = '2px solid #2563eb';
    setTimeout(() => globalSchemaTA.style.outline = '', 2000);
  });

  document.getElementById('btn-test-rich-results')?.addEventListener('click', () => {
    window.open('https://search.google.com/test/rich-results', '_blank');
  });

  // ── Content & Keyword Analyzer ─────────────────────────────────────────────
  document.getElementById('btn-run-analyzer')?.addEventListener('click', async function() {
    const pageSelect = document.getElementById('analyzer_page_select');
    const focusKwInput = document.getElementById('analyzer_focus_kw');
    const loading = document.getElementById('analyzer_loading');
    const results = document.getElementById('analyzer_results');

    const target = pageSelect?.value || '';
    const focusKw = focusKwInput?.value || '';

    if (!target) {
      alert('Please choose a page from the dropdown to analyze.');
      return;
    }

    if (loading) loading.style.display = 'block';
    if (results) results.style.display = 'none';

    try {
      const fd = new FormData();
      fd.append('target', target);
      fd.append('focus_keyword', focusKw);

      const res = await fetch('?ajax=analyze_content', { method: 'POST', body: fd });
      const data = await res.json();

      if (loading) loading.style.display = 'none';

      if (data.ok && data.analysis) {
        const a = data.analysis;
        if (results) results.style.display = 'block';

        // Render metrics
        const metricsEl = document.getElementById('analyzer_metrics');
        if (metricsEl) {
          metricsEl.innerHTML = `
            <div class="seo-metric-pill pill-ok">
              <span class="seo-metric-num">${a.word_count.toLocaleString()}</span>
              <span class="seo-metric-lbl">Total Words</span>
            </div>
            <div class="seo-metric-pill">
              <span class="seo-metric-num">${a.reading_time_min} min</span>
              <span class="seo-metric-lbl">Reading Time</span>
            </div>
            <div class="seo-metric-pill ${a.flesch_score >= 60 ? 'pill-ok' : 'pill-warn'}">
              <span class="seo-metric-num">${a.flesch_score}</span>
              <span class="seo-metric-lbl">Flesch Reading Score</span>
            </div>
            <div class="seo-metric-pill">
              <span class="seo-metric-num">${a.headings.length}</span>
              <span class="seo-metric-lbl">Headings Count</span>
            </div>
          `;
        }

        // Render Headings
        const hIssues = document.getElementById('analyzer_heading_issues');
        if (hIssues) {
          if (a.heading_issues.length > 0) {
            hIssues.innerHTML = a.heading_issues.map(iss => `<div style="font-size:0.78rem;color:#b45309;background:#fef3c7;padding:6px 10px;border-radius:6px;margin-bottom:4px"><i class="fas fa-triangle-exclamation"></i> ${iss}</div>`).join('');
          } else {
            hIssues.innerHTML = '<span style="color:#16a34a;font-size:0.8rem;font-weight:600"><i class="fas fa-check-circle"></i> Clean heading hierarchy (H1 -> H2 -> H3)</span>';
          }
        }

        const hList = document.getElementById('analyzer_headings_list');
        if (hList) {
          hList.innerHTML = a.headings.map(h => `
            <li class="heading-tree-item" style="margin-left:${(h.level - 1) * 16}px">
              <span class="heading-badge tag-${h.tag}">${h.tag.toUpperCase()}</span>
              <span style="font-weight:500">${h.text || '<em>(Empty heading text)</em>'}</span>
            </li>
          `).join('');
        }

        // Render Keyword Densities
        const focusRep = document.getElementById('analyzer_focus_report');
        if (focusRep) {
          if (a.focus_check) {
            const fc = a.focus_check;
            focusRep.innerHTML = `
              <div style="background:${fc.is_optimal ? '#dcfce7' : '#fef3c7'};border:1px solid ${fc.is_optimal ? '#86efac' : '#fde047'};border-radius:8px;padding:10px 12px;font-size:0.8rem;color:#1e293b;margin-bottom:12px">
                <strong style="color:${fc.is_optimal ? '#15803d' : '#854d0e'}">Focus Keyword: "${fc.keyword}"</strong>
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:6px">
                  <span>Occurrences: <strong>${fc.count}</strong></span>
                  <span>Density: <strong>${fc.density}%</strong> (${fc.is_optimal ? 'Optimal 0.5–2.5%' : 'Needs attention'})</span>
                  <span>In Title: <strong>${fc.in_title ? '✓ Yes' : '✗ No'}</strong></span>
                  <span>In H1: <strong>${fc.in_h1 ? '✓ Yes' : '✗ No'}</strong></span>
                  <span>In Meta: <strong>${fc.in_desc ? '✓ Yes' : '✗ No'}</strong></span>
                </div>
              </div>
            `;
          } else {
            focusRep.innerHTML = '';
          }
        }

        const densTbody = document.querySelector('#analyzer_density_table tbody');
        if (densTbody) {
          densTbody.innerHTML = a.top_keywords.map(kw => `
            <tr>
              <td><strong>${kw.keyword}</strong></td>
              <td>${kw.count}</td>
              <td><span class="status-badge ${kw.density > 3.0 ? 'status-danger' : 'status-published'}">${kw.density}%</span></td>
            </tr>
          `).join('');
        }
      } else {
        alert(data.error || 'Failed to analyze page.');
      }
    } catch(e) {
      if (loading) loading.style.display = 'none';
      alert('Analysis request failed: ' + e.message);
    }
  });

  // ── Ping Search Engines ───────────────────────────────────────────────────
  document.getElementById('btn-ping-engines')?.addEventListener('click', async function() {
    const btn = this;
    const status = document.getElementById('ping-engines-status');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Pinging…';
    if (status) status.textContent = '';

    try {
      const fd = new FormData();
      fd.append('_token', CSRF_TOKEN);
      const res = await fetch('?ajax=ping_engines', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.ok && data.results) {
        let msg = '';
        Object.entries(data.results).forEach(([eng, r]) => {
          msg += `${eng}: ${r.ok ? '✓ Received' : '✗ ' + r.message}  `;
        });
        if (status) {
          status.textContent = msg;
          status.style.color = '#16a34a';
        }
      } else {
        if (status) {
          status.textContent = data.error || 'Ping failed';
          status.style.color = '#dc2626';
        }
      }
    } catch(e) {
      if (status) {
        status.textContent = 'Request error';
        status.style.color = '#dc2626';
      }
    }
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-paper-plane"></i> Ping Google &amp; Bing Now';
  });

})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

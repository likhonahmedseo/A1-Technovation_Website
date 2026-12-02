<?php
declare(strict_types=1);

require_once __DIR__ . '/../php/cms/bootstrap.php';

cms_require_login();

$pageTitle = 'Mail Copies';
$activeNav = 'mail';
$errorMessage = '';
$selectedIds = [];

// AJAX endpoint to fetch past replies for a submission
if ((string) cms_query('ajax') === 'get_replies') {
    $subId = cms_query_int('submission_id');
    $replies = cms_get_contact_submission_replies($subId);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'replies' => array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'admin_name' => (string) ($r['admin_name'] ?? 'Admin'),
                'subject' => (string) ($r['subject'] ?? ''),
                'message' => (string) ($r['message'] ?? ''),
                'sent_status' => (string) ($r['sent_status'] ?? 'sent'),
                'created_at' => (string) ($r['created_at'] ?? ''),
                'formatted_date' => cms_format_date((string) ($r['created_at'] ?? ''), 'M j, Y \a\t g:i A'),
            ];
        }, $replies),
    ]);
    exit;
}

if (cms_is_post()) {
    try {
        cms_require_csrf();
        $action = (string) cms_post('action');
        $selectedIds = array_values(array_filter(array_map('intval', (array) cms_post('selected_ids', []))));
        if ($selectedIds === [] && cms_post('single_id')) {
            $singleId = (int) cms_post('single_id');
            if ($singleId > 0) {
                $selectedIds = [$singleId];
            }
        }

        // Direct Email Reply Handler
        if ($action === 'send_direct_reply' || (string) cms_query('ajax') === 'send_reply') {
            $subId = (int) cms_post('submission_id');
            $toEmail = (string) cms_post('to_email');
            $toName = (string) cms_post('to_name');
            $subject = (string) cms_post('subject');
            $message = (string) cms_post('message');
            $quoteOriginal = (bool) cms_post('quote_original', true);
            $markReviewed = (bool) cms_post('mark_reviewed', true);

            $result = cms_send_contact_reply(
                $subId,
                $toEmail,
                $toName,
                $subject,
                $message,
                $quoteOriginal,
                $markReviewed
            );

            if ((string) cms_query('ajax') === 'send_reply' || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($result);
                exit;
            }

            if ($result['success']) {
                cms_flash_set('success', $result['message']);
            } else {
                cms_flash_set('error', $result['error'] ?? 'Failed to send email reply.');
            }
            cms_redirect('admin/mail.php');
        }

        if ($action === 'export_selected') {
            if ($selectedIds === []) {
                throw new RuntimeException('Select at least one mail copy to export.');
            }
            $csv = cms_export_contact_submissions_csv($selectedIds);
            cms_log_activity('export_contact_mail_selected', 'mail', 0, count($selectedIds) . ' selected');
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="mail-copies-selected-' . date('Y-m-d-His') . '.csv"');
            header('Content-Length: ' . strlen($csv));
            echo $csv;
            exit;
        }

        if ($action === 'mark_reviewed') {
            $count = cms_update_contact_submission_status($selectedIds, 'reviewed');
            cms_flash_set('success', "$count mail copy/copies marked as reviewed.");
            cms_redirect('admin/mail.php');
        }

        if ($action === 'archive_selected') {
            $count = cms_update_contact_submission_status($selectedIds, 'archived');
            cms_flash_set('success', "$count mail copy/copies archived.");
            cms_redirect('admin/mail.php');
        }
    } catch (Throwable $exception) {
        if ((string) cms_query('ajax') === 'send_reply' || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $exception->getMessage()]);
            exit;
        }
        $errorMessage = $exception->getMessage();
    }
}

if ((string) cms_query('download') === 'csv') {
    $csv = cms_export_contact_submissions_csv();
    cms_log_activity('export_contact_mail_all', 'mail');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mail-copies-' . date('Y-m-d-His') . '.csv"');
    header('Content-Length: ' . strlen($csv));
    echo $csv;
    exit;
}

$page = max(1, cms_query_int('page', 1));
$perPage = 50;
$total = cms_contact_submissions_count();
$mailCopies = cms_get_contact_submissions($perPage, ($page - 1) * $perPage);
$totalPages = max(1, (int) ceil($total / $perPage));
$statusCounts = [
    'new' => 0,
    'reviewed' => 0,
    'archived' => 0,
];

try {
    if (cms_ensure_contact_submissions_schema()) {
        $statusRows = cms_db()->query('SELECT status, COUNT(*) AS total FROM contact_submissions GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($statusRows as $statusRow) {
            $statusKey = (string) ($statusRow['status'] ?? '');
            if (array_key_exists($statusKey, $statusCounts)) {
                $statusCounts[$statusKey] = (int) $statusRow['total'];
            }
        }
    }
} catch (Throwable $exception) {
    // Keep the inbox usable even if metrics cannot be calculated.
}

require __DIR__ . '/includes/header.php';
?>
<section class="admin-topbar">
  <div>
    <span class="admin-kicker"><i class="fas fa-envelope-open-text"></i> Mail Copies</span>
    <h1 class="admin-page-title">Website contact mail copies</h1>
    <p class="admin-page-copy">Every saved public contact form message in one dashboard inbox, with instant email replies, templates, and CSV export.</p>
  </div>
  <div class="card-actions">
    <a href="<?= cms_e(cms_url('admin/mail.php?download=csv')) ?>" class="admin-btn admin-btn-primary"><i class="fas fa-file-csv"></i> Export all CSV</a>
  </div>
</section>

<?php if ($errorMessage !== ''): ?><div class="flash flash-error"><?= cms_e($errorMessage) ?></div><?php endif; ?>

<section class="utility-metrics mail-metrics" aria-label="Mail copy summary">
  <article class="utility-metric">
    <i class="fas fa-inbox"></i>
    <span>Total Messages</span>
    <strong><?= number_format($total) ?></strong>
    <p>Saved contact form submissions.</p>
  </article>
  <article class="utility-metric">
    <i class="fas fa-circle-dot"></i>
    <span>New</span>
    <strong><?= number_format($statusCounts['new']) ?></strong>
    <p>Waiting for first review.</p>
  </article>
  <article class="utility-metric">
    <i class="fas fa-check-double"></i>
    <span>Reviewed</span>
    <strong><?= number_format($statusCounts['reviewed']) ?></strong>
    <p>Handled by the team.</p>
  </article>
  <article class="utility-metric">
    <i class="fas fa-box-archive"></i>
    <span>Archived</span>
    <strong><?= number_format($statusCounts['archived']) ?></strong>
    <p>Stored for records.</p>
  </article>
</section>

<section class="table-card mail-inbox-card">
  <div class="utility-card-head">
    <div>
      <h2><i class="fas fa-envelope-open-text"></i> Contact inbox</h2>
      <p><?= number_format($total) ?> saved contact message<?= $total === 1 ? '' : 's' ?>. Select messages to export, review, or reply directly.</p>
    </div>
  </div>

  <?php if ($mailCopies === []): ?>
    <div class="empty-state">No public contact mail copies are stored yet. Confirm the contact form database env vars are configured.</div>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
      <div class="mail-bulkbar">
        <div>
          <strong>Bulk actions</strong>
          <span>Select one or more messages from the table below.</span>
        </div>
        <div class="admin-action-row">
          <button type="submit" name="action" value="export_selected" class="admin-btn admin-btn-outline admin-btn-sm"><i class="fas fa-download"></i> Export selected</button>
          <button type="submit" name="action" value="mark_reviewed" class="admin-btn admin-btn-outline admin-btn-sm"><i class="fas fa-check"></i> Mark reviewed</button>
          <button type="submit" name="action" value="archive_selected" class="admin-btn admin-btn-danger admin-btn-sm" onclick="return confirm('Archive selected mail copies?')"><i class="fas fa-box-archive"></i> Archive selected</button>
        </div>
      </div>
      <div class="table-scroll">
        <table class="mail-table">
          <thead>
            <tr>
              <th><input type="checkbox" data-check-all="[name='selected_ids[]']" aria-label="Select all mail copies" /></th>
              <th>Contact</th>
              <th>Service</th>
              <th>Message</th>
              <th>Status</th>
              <th>Received</th>
              <th style="text-align:right">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($mailCopies as $mail): ?>
              <?php
                $mailId = (int) $mail['id'];
                $status = (string) ($mail['status'] ?? 'new');
                $statusClass = in_array($status, ['new', 'reviewed', 'archived'], true) ? $status : 'new';
                $replyCount = (int) ($mail['reply_count'] ?? 0);
                $lastRepliedAt = (string) ($mail['last_replied_at'] ?? '');
                $lastReplyBy = (string) ($mail['last_reply_by'] ?? '');
                $sourcePage = trim((string) ($mail['source_page'] ?? ''));
                $budgetRange = trim((string) ($mail['budget_range'] ?? ''));
                $phone = trim((string) ($mail['phone'] ?? ''));
                $company = trim((string) ($mail['company'] ?? ''));
                $country = trim((string) ($mail['country_name'] ?? ''));
                $ipAddress = trim((string) ($mail['ip_address'] ?? ''));
                $rawMessage = (string) ($mail['message'] ?? '');
                $isLongMessage = mb_strlen($rawMessage) > 160;
                $previewMessage = $isLongMessage ? mb_strimwidth($rawMessage, 0, 160, '...') : $rawMessage;
              ?>
              <tr class="mail-row mail-row-<?= cms_e($statusClass) ?>" id="mail-row-<?= $mailId ?>">
                <td><input type="checkbox" name="selected_ids[]" value="<?= $mailId ?>" aria-label="Select mail from <?= cms_e((string) $mail['full_name']) ?>" /></td>
                <td>
                  <div class="mail-contact">
                    <strong><?= cms_e((string) $mail['full_name']) ?></strong>
                    <span class="mail-contact-line">
                      <a href="mailto:<?= cms_e((string) $mail['email']) ?>"><i class="fas fa-envelope"></i> <?= cms_e((string) $mail['email']) ?></a>
                      <?php if ($phone !== ''): ?><span><i class="fas fa-phone"></i> <?= cms_e($phone) ?></span><?php endif; ?>
                    </span>
                    <?php if ($company !== ''): ?><span class="mail-company"><i class="fas fa-building"></i> <?= cms_e($company) ?></span><?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="mail-service"><?= cms_e((string) ($mail['service_interest'] ?? 'General inquiry')) ?></div>
                  <?php if ($budgetRange !== ''): ?>
                    <span class="mail-budget"><i class="fas fa-dollar-sign"></i> <?= cms_e($budgetRange) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="mail-message">
                    <p class="mail-message-preview" id="mail-preview-<?= $mailId ?>"><?= nl2br(cms_e($previewMessage)) ?></p>
                    <?php if ($isLongMessage): ?>
                      <div class="mail-message-full" id="mail-full-<?= $mailId ?>" style="display:none"><?= nl2br(cms_e($rawMessage)) ?></div>
                      <div class="mail-message-actions">
                        <button type="button" class="mail-inline-toggle-btn" data-target="<?= $mailId ?>" aria-expanded="false">
                          <i class="fas fa-chevron-down"></i> Show full text
                        </button>
                        <button type="button" class="mail-open-modal-link" data-mail-id="<?= $mailId ?>" title="View formatted email details">
                          <i class="fas fa-up-right-from-square"></i> Full modal
                        </button>
                      </div>
                    <?php else: ?>
                      <div class="mail-message-actions">
                        <button type="button" class="mail-open-modal-link" data-mail-id="<?= $mailId ?>" title="View formatted email details">
                          <i class="fas fa-up-right-from-square"></i> Full email
                        </button>
                      </div>
                    <?php endif; ?>
                    <?php if ($sourcePage !== ''): ?>
                      <span class="mail-source"><i class="fas fa-link"></i> <?= cms_e($sourcePage) ?></span>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                    <span class="mail-status mail-status-<?= cms_e($statusClass) ?>" id="status-badge-<?= $mailId ?>">
                      <i class="fas fa-circle"></i><?= cms_e($status) ?>
                    </span>
                    <span class="mail-reply-pill" id="reply-pill-<?= $mailId ?>" style="<?= $replyCount > 0 ? '' : 'display:none' ?>" title="<?= $replyCount > 0 ? 'Replied by ' . cms_e($lastReplyBy !== '' ? $lastReplyBy : 'Admin') . ($lastRepliedAt !== '' ? ' on ' . cms_e(cms_format_date($lastRepliedAt, 'M j, Y')) : '') : '' ?>">
                      <i class="fas fa-reply"></i> <span id="reply-pill-count-<?= $mailId ?>"><?= $replyCount ?></span>
                    </span>
                  </div>
                </td>
                <td>
                  <div class="mail-received">
                    <strong><?= cms_e(cms_format_date((string) $mail['created_at'], 'M j, Y')) ?></strong>
                    <span><?= cms_e(cms_format_date((string) $mail['created_at'], 'g:i A')) ?></span>
                    <?php if ($country !== '' || $ipAddress !== ''): ?><span><?= cms_e(trim($country . ' ' . $ipAddress)) ?></span><?php endif; ?>
                  </div>
                </td>
                <td style="text-align:right">
                  <div style="display:inline-flex;gap:6px;justify-content:flex-end">
                    <button type="button" class="admin-btn admin-btn-primary admin-btn-sm mail-open-reply-btn" data-mail-id="<?= $mailId ?>" title="Directly compose email reply">
                      <i class="fas fa-reply"></i> Reply
                    </button>
                    <button type="button" class="admin-btn admin-btn-outline admin-btn-sm mail-open-modal-btn" data-mail-id="<?= $mailId ?>" title="Open full email details">
                      <i class="fas fa-eye"></i> View
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </form>

    <?php if ($totalPages > 1): ?>
      <div class="admin-action-row mail-pagination">
        <?php if ($page > 1): ?><a class="admin-btn admin-btn-outline admin-btn-sm" href="<?= cms_e(cms_url('admin/mail.php?page=' . ($page - 1))) ?>"><i class="fas fa-arrow-left"></i> Previous</a><?php endif; ?>
        <span class="muted">Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?><a class="admin-btn admin-btn-outline admin-btn-sm" href="<?= cms_e(cms_url('admin/mail.php?page=' . ($page + 1))) ?>">Next <i class="fas fa-arrow-right"></i></a><?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- Full Email View & Direct Reply Modal Dialog -->
<div id="mailDetailModal" class="mail-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modalSenderName">
  <div class="mail-modal-dialog">
    <div class="mail-modal-header">
      <div class="mail-modal-title-group">
        <div class="mail-modal-icon">
          <i class="fas fa-envelope-open-text" id="modalHeaderIcon"></i>
        </div>
        <div>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <h3 id="modalSenderName" class="mail-modal-title">Sender Name</h3>
            <span id="modalStatusBadge" class="mail-status mail-status-new">New</span>
          </div>
          <span id="modalReceivedTime" class="mail-modal-subtitle">Oct 9, 2026 at 6:23 PM</span>
        </div>
      </div>
      <button type="button" class="mail-modal-close" id="closeMailModalBtn" aria-label="Close dialog">&times;</button>
    </div>

    <!-- Modal Tabs -->
    <div class="mail-modal-tabs">
      <button type="button" class="mail-modal-tab is-active" id="tabViewEmail" data-tab="view">
        <i class="fas fa-envelope-open-text"></i> Message Details
      </button>
      <button type="button" class="mail-modal-tab" id="tabReplyEmail" data-tab="reply">
        <i class="fas fa-reply"></i> Direct Reply Composer
      </button>
    </div>

    <div class="mail-modal-body">
      <!-- 1. VIEW MESSAGE DETAILS SECTION -->
      <div id="modalViewSection">
        <!-- Contact Info Cards -->
        <div class="mail-modal-meta-grid">
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-envelope"></i> Email</span>
            <a id="modalEmailLink" href="#" class="mail-meta-value mail-email-link"></a>
          </div>
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-phone"></i> Phone</span>
            <span id="modalPhone" class="mail-meta-value">—</span>
          </div>
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-building"></i> Company</span>
            <span id="modalCompany" class="mail-meta-value">—</span>
          </div>
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-briefcase"></i> Service Requested</span>
            <span id="modalService" class="mail-meta-value">—</span>
          </div>
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-dollar-sign"></i> Budget</span>
            <span id="modalBudget" class="mail-meta-value">—</span>
          </div>
          <div class="mail-meta-item">
            <span class="mail-meta-label"><i class="fas fa-globe"></i> Location / IP</span>
            <span id="modalLocation" class="mail-meta-value">—</span>
          </div>
        </div>

        <div id="modalSourcePageRow" class="mail-meta-source-row" style="display:none">
          <span class="mail-meta-label"><i class="fas fa-link"></i> Submitted From Page:</span>
          <a id="modalSourcePageLink" href="#" target="_blank" rel="noopener" class="mail-source-url" style="color:var(--admin-primary);word-break:break-all"></a>
        </div>

        <!-- Full Message Section -->
        <div class="mail-modal-message-box">
          <div class="mail-message-box-header">
            <strong><i class="fas fa-message"></i> Complete Email Message</strong>
            <button type="button" class="admin-btn admin-btn-ghost admin-btn-sm" id="copyMessageBtn" title="Copy full message text">
              <i class="fas fa-copy"></i> Copy text
            </button>
          </div>
          <div id="modalFullMessage" class="mail-message-full-content"></div>
        </div>

        <!-- Past Replies Thread -->
        <div id="modalPastRepliesWrap" style="margin-top:20px;display:none">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
            <strong style="font-size:0.88rem;color:var(--admin-text)"><i class="fas fa-history"></i> Sent Replies History (<span id="pastRepliesCount">0</span>)</strong>
          </div>
          <div id="pastRepliesList"></div>
        </div>
      </div>

      <!-- 2. DIRECT REPLY COMPOSER SECTION -->
      <div id="modalReplySection" style="display:none">
        <div id="replyFeedbackAlert" style="display:none;margin-bottom:14px"></div>

        <div class="mail-reply-recipient-badge">
          <div>
            <strong>To:</strong> <span id="composerRecipientName">Client</span> &lt;<span id="composerRecipientEmail"></span>&gt;
          </div>
          <span style="font-size:0.82rem;color:var(--admin-muted)"><i class="fas fa-paper-plane"></i> Sent via A1 Technovation Mailer</span>
        </div>

        <div class="admin-field" style="margin-bottom:14px">
          <label class="admin-label" for="composerSubject">Email Subject <span class="admin-required">*</span></label>
          <input type="text" id="composerSubject" class="admin-input" placeholder="Subject line..." required />
        </div>

        <div class="admin-field" style="margin-bottom:14px">
          <label class="admin-label" for="composerTemplate">
            <i class="fas fa-bolt" style="color:#f59e0b"></i> Quick Response Canned Template (Auto-fills reply)
          </label>
          <select id="composerTemplate" class="admin-select">
            <option value="">-- Select a response template or write custom reply --</option>
            <option value="consultation">📅 Schedule Free Discovery / Consultation Call</option>
            <option value="proposal">📊 Proposal & Scope Analysis Follow-up</option>
            <option value="more_info">❓ Request Additional Project Details</option>
            <option value="confirm">🤝 General Thank You & Acknowledgement</option>
            <option value="clear">🧹 Clear Message (Start from blank)</option>
          </select>
        </div>

        <div class="admin-field" style="margin-bottom:14px">
          <label class="admin-label" for="composerMessage">Response Message <span class="admin-required">*</span></label>
          <textarea id="composerMessage" class="admin-textarea" rows="8" placeholder="Type your response to the client..." required style="min-height:160px;font-family:inherit;line-height:1.6"></textarea>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:0.8rem;color:var(--admin-muted)">
            <span><i class="fas fa-check-circle" style="color:#10b981"></i> Formatted with brand header, WhatsApp CTA, and signature footer automatically</span>
            <span id="composerCharCount">0 characters</span>
          </div>
        </div>

        <div style="display:flex;gap:20px;flex-wrap:wrap;margin:12px 0 16px">
          <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.875rem;cursor:pointer">
            <input type="checkbox" id="composerQuoteOriginal" checked />
            <span>Include original client message below reply</span>
          </label>
          <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.875rem;cursor:pointer">
            <input type="checkbox" id="composerMarkReviewed" checked />
            <span>Mark submission status as <strong>Reviewed</strong></span>
          </label>
        </div>
      </div>
    </div>

    <!-- Modal Footer Actions -->
    <div class="mail-modal-footer">
      <div class="mail-footer-left">
        <form method="post" id="modalStatusForm" style="display:inline-flex;gap:8px">
          <input type="hidden" name="_token" value="<?= cms_e(cms_csrf_token()) ?>" />
          <input type="hidden" name="single_id" id="modalSingleId" value="" />
          <button type="submit" name="action" value="mark_reviewed" id="modalMarkReviewedBtn" class="admin-btn admin-btn-outline admin-btn-sm">
            <i class="fas fa-check"></i> Mark reviewed
          </button>
          <button type="submit" name="action" value="archive_selected" id="modalArchiveBtn" class="admin-btn admin-btn-outline admin-btn-sm" style="color:var(--admin-danger);border-color:rgba(220,38,38,0.2)" onclick="return confirm('Archive this message?')">
            <i class="fas fa-box-archive"></i> Archive
          </button>
        </form>
      </div>
      <div class="mail-footer-right" style="display:inline-flex;gap:8px;align-items:center">
        <!-- View Tab Button: Switches to Composer -->
        <button type="button" id="modalReplyToggleBtn" class="admin-btn admin-btn-primary admin-btn-sm">
          <i class="fas fa-reply"></i> Reply Directly
        </button>
        <!-- Composer Tab Button: Sends the email -->
        <button type="button" id="modalSendReplySubmitBtn" class="admin-btn admin-btn-primary admin-btn-sm" style="display:none">
          <i class="fas fa-paper-plane"></i> Send Reply Email
        </button>
        <!-- Fallback external mail link -->
        <a id="modalExternalMailBtn" href="#" class="admin-btn admin-btn-outline admin-btn-sm" title="Open external email client (Outlook, Thunderbird, etc.)">
          <i class="fas fa-arrow-up-right-from-square"></i> External App
        </a>
        <button type="button" class="admin-btn admin-btn-ghost admin-btn-sm" id="closeMailModalBtn2">Close</button>
      </div>
    </div>
  </div>
</div>

<script id="mailCopiesData" type="application/json">
<?= json_encode(array_map(static function (array $m): array {
    return [
        'id'               => (int) $m['id'],
        'full_name'        => (string) ($m['full_name'] ?? 'Anonymous'),
        'email'            => (string) ($m['email'] ?? ''),
        'phone'            => (string) ($m['phone'] ?? ''),
        'company'          => (string) ($m['company'] ?? ''),
        'service_interest' => (string) ($m['service_interest'] ?? 'General inquiry'),
        'budget_range'     => (string) ($m['budget_range'] ?? ''),
        'message'          => (string) ($m['message'] ?? ''),
        'source_page'      => (string) ($m['source_page'] ?? ''),
        'status'           => (string) ($m['status'] ?? 'new'),
        'reply_count'      => (int) ($m['reply_count'] ?? 0),
        'last_replied_at'  => (string) ($m['last_replied_at'] ?? ''),
        'last_reply_by'    => (string) ($m['last_reply_by'] ?? ''),
        'last_reply_subject' => (string) ($m['last_reply_subject'] ?? ''),
        'created_at'       => (string) ($m['created_at'] ?? ''),
        'formatted_date'   => cms_format_date((string) $m['created_at'], 'M j, Y \a\t g:i A'),
        'country_name'     => (string) ($m['country_name'] ?? ''),
        'ip_address'       => (string) ($m['ip_address'] ?? ''),
    ];
}, $mailCopies), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>

<script>
(function () {
  const CSRF_TOKEN = <?= json_encode(cms_csrf_token()) ?>;

  // Parse message data
  const mailMap = {};
  try {
    const dataEl = document.getElementById('mailCopiesData');
    if (dataEl) {
      const items = JSON.parse(dataEl.textContent);
      items.forEach(item => { mailMap[item.id] = item; });
    }
  } catch (err) {
    console.error('Failed to parse mail copies data:', err);
  }

  // 1. Inline expand/collapse toggles
  document.querySelectorAll('.mail-inline-toggle-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const targetId = this.getAttribute('data-target');
      const previewEl = document.getElementById('mail-preview-' + targetId);
      const fullEl    = document.getElementById('mail-full-' + targetId);
      if (!previewEl || !fullEl) return;

      const isExpanded = fullEl.style.display !== 'none';
      if (isExpanded) {
        fullEl.style.display = 'none';
        previewEl.style.display = '';
        this.innerHTML = '<i class="fas fa-chevron-down"></i> Show full text';
        this.setAttribute('aria-expanded', 'false');
      } else {
        fullEl.style.display = '';
        previewEl.style.display = 'none';
        this.innerHTML = '<i class="fas fa-chevron-up"></i> Show less';
        this.setAttribute('aria-expanded', 'true');
      }
    });
  });

  // 2. Modal & Tab Elements
  const modal           = document.getElementById('mailDetailModal');
  const closeBtn1       = document.getElementById('closeMailModalBtn');
  const closeBtn2       = document.getElementById('closeMailModalBtn2');
  const copyBtn         = document.getElementById('copyMessageBtn');
  const tabView         = document.getElementById('tabViewEmail');
  const tabReply        = document.getElementById('tabReplyEmail');
  const viewSection     = document.getElementById('modalViewSection');
  const replySection    = document.getElementById('modalReplySection');
  const replyToggleBtn  = document.getElementById('modalReplyToggleBtn');
  const sendReplyBtn    = document.getElementById('modalSendReplySubmitBtn');
  const externalMailBtn = document.getElementById('modalExternalMailBtn');
  const feedbackAlert   = document.getElementById('replyFeedbackAlert');

  // Composer fields
  const recipientNameEl  = document.getElementById('composerRecipientName');
  const recipientEmailEl = document.getElementById('composerRecipientEmail');
  const subjectInput     = document.getElementById('composerSubject');
  const templateSelect   = document.getElementById('composerTemplate');
  const messageTextarea  = document.getElementById('composerMessage');
  const charCountEl      = document.getElementById('composerCharCount');
  const quoteCheckbox    = document.getElementById('composerQuoteOriginal');
  const reviewedCheckbox = document.getElementById('composerMarkReviewed');

  let currentMail = null;
  let activeTab = 'view'; // 'view' or 'reply'

  function switchTab(target) {
    activeTab = target;
    if (target === 'reply') {
      tabView.classList.remove('is-active');
      tabReply.classList.add('is-active');
      viewSection.style.display = 'none';
      replySection.style.display = 'block';
      replyToggleBtn.style.display = 'none';
      sendReplyBtn.style.display = 'inline-flex';
      setTimeout(() => messageTextarea.focus(), 100);
    } else {
      tabView.classList.add('is-active');
      tabReply.classList.remove('is-active');
      viewSection.style.display = 'block';
      replySection.style.display = 'none';
      replyToggleBtn.style.display = 'inline-flex';
      sendReplyBtn.style.display = 'none';
    }
  }

  if (tabView) tabView.addEventListener('click', () => switchTab('view'));
  if (tabReply) tabReply.addEventListener('click', () => switchTab('reply'));
  if (replyToggleBtn) replyToggleBtn.addEventListener('click', () => switchTab('reply'));

  // Character counter
  if (messageTextarea && charCountEl) {
    messageTextarea.addEventListener('input', () => {
      charCountEl.textContent = messageTextarea.value.length + ' characters';
    });
  }

  // Response Templates
  if (templateSelect && messageTextarea) {
    templateSelect.addEventListener('change', function () {
      const val = this.value;
      if (!val || !currentMail) return;

      const name = (currentMail.full_name || 'there').split(' ')[0];
      const service = currentMail.service_interest || 'services';

      let text = '';
      if (val === 'consultation') {
        text = `Hi ${name},

Thank you for reaching out to A1 Technovation regarding ${service}. We would love to discuss your website and growth goals in detail.

Would you be available for a brief 15-minute consultation call this week? You can also message us directly on WhatsApp at +880 1799-976295 or reply with days and times that suit you best.

Looking forward to collaborating with you!`;
      } else if (val === 'proposal') {
        text = `Hi ${name},

Thank you for contacting A1 Technovation regarding ${service}. Our technical specialists have reviewed your project requirements.

We are currently preparing a tailored scope analysis and preliminary recommendations for your website. In the meantime, please feel free to share any specific target benchmarks or launch deadlines you have in mind.

We will have our full recommendations ready for you shortly.`;
      } else if (val === 'more_info') {
        text = `Hi ${name},

Thanks for your inquiry regarding A1 Technovation's ${service} services!

To ensure we provide the most accurate recommendation and project estimate, could you share a few additional details?
1. Your website URL and target geographic audience
2. Primary CMS or tech stack currently in use
3. Your main target milestones or timelines

Once we have this information, we will proceed immediately with your custom roadmap.`;
      } else if (val === 'confirm') {
        text = `Hi ${name},

Thank you for reaching out to A1 Technovation! We have received your inquiry regarding ${service} and appreciate your interest in working with us.

Our team is reviewing your message and will follow up with complete details within 24 hours.

If your request is urgent, feel free to connect with us directly on WhatsApp at +880 1799-976295.`;
      } else if (val === 'clear') {
        text = `Hi ${name},

`;
      }

      if (text !== '') {
        messageTextarea.value = text;
        charCountEl.textContent = text.length + ' characters';
      }
    });
  }

  // Load Past Replies via AJAX
  function loadPastReplies(submissionId) {
    const wrap = document.getElementById('modalPastRepliesWrap');
    const list = document.getElementById('pastRepliesList');
    const countEl = document.getElementById('pastRepliesCount');
    if (!wrap || !list || !countEl) return;

    list.innerHTML = '<div style="font-size:0.85rem;color:var(--admin-muted);padding:8px 0"><i class="fas fa-spinner fa-spin"></i> Checking sent replies...</div>';
    wrap.style.display = 'block';

    fetch('mail.php?ajax=get_replies&submission_id=' + encodeURIComponent(submissionId))
      .then(res => res.json())
      .then(data => {
        if (data.success && Array.isArray(data.replies) && data.replies.length > 0) {
          countEl.textContent = data.replies.length;
          let html = '';
          data.replies.forEach(r => {
            const safeSubject = escapeHtml(r.subject || 'Direct Response');
            const safeAdmin   = escapeHtml(r.admin_name || 'Admin');
            const safeDate    = escapeHtml(r.formatted_date || r.created_at);
            const safeMsg     = escapeHtml(r.message || '');
            html += `
              <div class="mail-thread-item">
                <div class="mail-thread-head">
                  <span><strong><i class="fas fa-paper-plane" style="color:var(--admin-primary)"></i> ${safeSubject}</strong></span>
                  <span>Sent by <strong>${safeAdmin}</strong> on ${safeDate}</span>
                </div>
                <div class="mail-thread-body">${safeMsg}</div>
              </div>
            `;
          });
          list.innerHTML = html;
        } else {
          wrap.style.display = 'none';
          countEl.textContent = '0';
          list.innerHTML = '';
        }
      })
      .catch(() => {
        wrap.style.display = 'none';
      });
  }

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  function openModal(id, startTab = 'view') {
    const mail = mailMap[id];
    if (!mail || !modal) return;
    currentMail = mail;

    document.getElementById('modalSenderName').textContent = mail.full_name || 'Anonymous';
    
    const badge = document.getElementById('modalStatusBadge');
    if (badge) {
      badge.className = 'mail-status mail-status-' + (mail.status || 'new');
      badge.innerHTML = '<i class="fas fa-circle"></i> ' + (mail.status || 'new');
    }

    document.getElementById('modalReceivedTime').textContent = mail.formatted_date ? 'Received ' + mail.formatted_date : '';
    
    const emailLink = document.getElementById('modalEmailLink');
    if (emailLink) {
      emailLink.textContent = mail.email || '—';
      emailLink.href = mail.email ? 'mailto:' + encodeURIComponent(mail.email) : '#';
    }

    document.getElementById('modalPhone').textContent    = mail.phone || '—';
    document.getElementById('modalCompany').textContent  = mail.company || '—';
    document.getElementById('modalService').textContent  = mail.service_interest || 'General inquiry';
    document.getElementById('modalBudget').textContent   = mail.budget_range || '—';

    const locationParts = [mail.country_name, mail.ip_address].filter(Boolean);
    document.getElementById('modalLocation').textContent = locationParts.length > 0 ? locationParts.join(' • ') : '—';

    const sourceRow  = document.getElementById('modalSourcePageRow');
    const sourceLink = document.getElementById('modalSourcePageLink');
    if (sourceRow && sourceLink) {
      if (mail.source_page) {
        sourceRow.style.display = 'flex';
        sourceLink.textContent = mail.source_page;
        sourceLink.href = mail.source_page;
      } else {
        sourceRow.style.display = 'none';
      }
    }

    // Full Message Body
    const msgBox = document.getElementById('modalFullMessage');
    if (msgBox) {
      msgBox.textContent = mail.message || '(Empty message)';
    }

    // Modal Actions Single ID
    const singleIdInput = document.getElementById('modalSingleId');
    if (singleIdInput) singleIdInput.value = mail.id;

    // Prepopulate Composer Fields
    if (recipientNameEl) recipientNameEl.textContent = mail.full_name || 'Client';
    if (recipientEmailEl) recipientEmailEl.textContent = mail.email || '';
    if (subjectInput) {
      const srv = mail.service_interest && mail.service_interest !== 'General inquiry' ? mail.service_interest : 'Your Website Inquiry';
      subjectInput.value = 'Re: ' + srv + ' — A1 Technovation';
    }

    // Initial greeting if empty
    if (messageTextarea) {
      const firstName = (mail.full_name || '').split(' ')[0];
      const srv = mail.service_interest || 'services';
      messageTextarea.value = `Hi ${firstName || 'there'},

Thank you for contacting A1 Technovation regarding ${srv}. We have reviewed your inquiry and would be glad to help.

`;
      if (charCountEl) charCountEl.textContent = messageTextarea.value.length + ' characters';
    }

    // Reset template dropdown
    if (templateSelect) templateSelect.selectedIndex = 0;

    // Reset feedback
    if (feedbackAlert) {
      feedbackAlert.style.display = 'none';
      feedbackAlert.className = '';
      feedbackAlert.textContent = '';
    }

    // External mailto setup
    if (externalMailBtn) {
      if (mail.email) {
        const extSubject = encodeURIComponent('Re: Inquiry regarding ' + (mail.service_interest || 'A1 Technovation'));
        externalMailBtn.href = 'mailto:' + encodeURIComponent(mail.email) + '?subject=' + extSubject;
        externalMailBtn.style.display = 'inline-flex';
      } else {
        externalMailBtn.style.display = 'none';
      }
    }

    // Load past sent replies
    loadPastReplies(mail.id);

    // Reset copy button
    if (copyBtn) {
      copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy text';
    }

    // Set initial tab
    switchTab(startTab);

    modal.style.display = 'flex';
    requestAnimationFrame(() => modal.classList.add('is-active'));
    document.body.style.overflow = 'hidden';
  }

  function closeModal() {
    if (!modal) return;
    modal.classList.remove('is-active');
    setTimeout(() => {
      modal.style.display = 'none';
      document.body.style.overflow = '';
    }, 200);
  }

  if (closeBtn1) closeBtn1.addEventListener('click', closeModal);
  if (closeBtn2) closeBtn2.addEventListener('click', closeModal);

  if (modal) {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal && modal.classList.contains('is-active')) {
      closeModal();
    }
  });

  // Attach open listeners: View Button
  document.querySelectorAll('.mail-open-modal-link, .mail-open-modal-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-mail-id');
      if (id) openModal(id, 'view');
    });
  });

  // Attach open listeners: Reply Button
  document.querySelectorAll('.mail-open-reply-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-mail-id');
      if (id) openModal(id, 'reply');
    });
  });

  // Copy full message
  if (copyBtn) {
    copyBtn.addEventListener('click', () => {
      if (!currentMail || !currentMail.message) return;
      navigator.clipboard.writeText(currentMail.message).then(() => {
        copyBtn.innerHTML = '<i class="fas fa-check" style="color:var(--admin-success)"></i> Copied!';
        setTimeout(() => {
          copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy text';
        }, 2200);
      }).catch(err => {
        console.error('Failed to copy message:', err);
      });
    });
  }

  // 3. SEND DIRECT REPLY VIA AJAX
  if (sendReplyBtn) {
    sendReplyBtn.addEventListener('click', function () {
      if (!currentMail) return;

      const subject = (subjectInput.value || '').trim();
      const message = (messageTextarea.value || '').trim();
      const quoteOriginal = quoteCheckbox ? (quoteCheckbox.checked ? 1 : 0) : 1;
      const markReviewed = reviewedCheckbox ? (reviewedCheckbox.checked ? 1 : 0) : 1;

      if (!subject) {
        alert('Please enter an email subject.');
        subjectInput.focus();
        return;
      }
      if (!message || message.length < 5) {
        alert('Please write your response message before sending.');
        messageTextarea.focus();
        return;
      }

      // Button loading state
      const originalBtnHtml = sendReplyBtn.innerHTML;
      sendReplyBtn.disabled = true;
      sendReplyBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending email...';

      if (feedbackAlert) {
        feedbackAlert.style.display = 'block';
        feedbackAlert.className = 'flash flash-info';
        feedbackAlert.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending email response to <strong>' + escapeHtml(currentMail.email) + '</strong>...';
      }

      const formData = new FormData();
      formData.append('_token', CSRF_TOKEN);
      formData.append('action', 'send_direct_reply');
      formData.append('submission_id', currentMail.id);
      formData.append('to_email', currentMail.email);
      formData.append('to_name', currentMail.full_name || '');
      formData.append('subject', subject);
      formData.append('message', message);
      formData.append('quote_original', quoteOriginal);
      formData.append('mark_reviewed', markReviewed);

      fetch('mail.php?ajax=send_reply', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        },
        body: formData
      })
      .then(res => res.json())
      .then(data => {
        sendReplyBtn.disabled = false;
        sendReplyBtn.innerHTML = originalBtnHtml;

        if (data.success) {
          if (feedbackAlert) {
            feedbackAlert.className = 'flash flash-success';
            feedbackAlert.innerHTML = '<i class="fas fa-check-circle"></i> ' + escapeHtml(data.message || 'Email sent successfully!');
          }

          // Update current mail status & counts
          currentMail.reply_count = (currentMail.reply_count || 0) + 1;
          if (markReviewed) {
            currentMail.status = 'reviewed';
          }

          // Update status badge in modal
          const modalBadge = document.getElementById('modalStatusBadge');
          if (modalBadge && markReviewed) {
            modalBadge.className = 'mail-status mail-status-reviewed';
            modalBadge.innerHTML = '<i class="fas fa-circle"></i> reviewed';
          }

          // Update row in table
          const rowBadge = document.getElementById('status-badge-' + currentMail.id);
          if (rowBadge && markReviewed) {
            rowBadge.className = 'mail-status mail-status-reviewed';
            rowBadge.innerHTML = '<i class="fas fa-circle"></i> reviewed';
          }
          const rowEl = document.getElementById('mail-row-' + currentMail.id);
          if (rowEl && markReviewed) {
            rowEl.classList.remove('mail-row-new');
            rowEl.classList.add('mail-row-reviewed');
          }

          // Update reply pill in table
          const pillEl = document.getElementById('reply-pill-' + currentMail.id);
          const countEl = document.getElementById('reply-pill-count-' + currentMail.id);
          if (pillEl) {
            pillEl.style.display = 'inline-flex';
            pillEl.title = 'Replied on ' + (data.replied_at || 'just now');
            if (countEl) countEl.textContent = currentMail.reply_count;
          }

          // Refresh past replies
          loadPastReplies(currentMail.id);

          // Clear textarea or offer confirmation
          setTimeout(() => {
            switchTab('view');
          }, 1500);
        } else {
          if (feedbackAlert) {
            feedbackAlert.className = 'flash flash-error';
            feedbackAlert.innerHTML = '<i class="fas fa-triangle-exclamation"></i> ' + escapeHtml(data.error || 'Failed to send email.');
          }
        }
      })
      .catch(err => {
        sendReplyBtn.disabled = false;
        sendReplyBtn.innerHTML = originalBtnHtml;
        if (feedbackAlert) {
          feedbackAlert.className = 'flash flash-error';
          feedbackAlert.innerHTML = '<i class="fas fa-triangle-exclamation"></i> Network error: ' + escapeHtml(err.message || 'Could not send reply.');
        }
      });
    });
  }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>

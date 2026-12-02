/**
 * A1 Technovation - Live Chat with Instant Auto-Replies + WhatsApp / Telegram Handoff
 * Version: 3.0 (2026-12-02)
 *
 * How it works:
 * 1. The visitor asks a question (or taps a quick topic) inside the website chat.
 * 2. The widget answers instantly from the knowledge base below (no API key, no server cost).
 * 3. Every answer offers a one-tap handoff to WhatsApp (message pre-filled) or Telegram
 *    (message copied to the clipboard, because Telegram user links cannot pre-fill text).
 *
 * To edit answers: change the INTENTS list below. Keep facts verified (no invented prices or results).
 * Previous version saved as js/whatsapp-chat.backup-2026-12-02.js
 */

(function () {
  'use strict';

  /* ------------------------------------------------------------------ */
  /* SETTINGS                                                            */
  /* ------------------------------------------------------------------ */
  var WA_PHONE = '8801799976295';
  var WA_DISPLAY_PHONE = '+880 1799-976295';
  var TG_USERNAME = 'likhonahmedseo';
  var EMAIL = 'info.a1technovation@gmail.com';
  var TYPING_DELAY_MS = 900;

  // Office hours in Bangladesh time (Asia/Dhaka). 0 = Sunday ... 6 = Saturday. [openHour, closeHour]
  var OFFICE_HOURS = {
    1: [9, 19], 2: [9, 19], 3: [9, 19], 4: [9, 19], 5: [9, 19],
    6: [10, 16]
  };

  /* ------------------------------------------------------------------ */
  /* KNOWLEDGE BASE (auto-replies)                                       */
  /* Each intent: id, label (sent with the WhatsApp handoff), keywords,  */
  /* reply (HTML), and optional follow-up chips.                         */
  /* ------------------------------------------------------------------ */
  var INTENTS = [
    {
      id: 'greeting',
      label: 'General inquiry',
      keywords: ['hi', 'hello', 'hey', 'salam', 'assalamu', 'good morning', 'good evening', '\u09B9\u09CD\u09AF\u09BE\u09B2\u09CB', '\u09B8\u09BE\u09B2\u09BE\u09AE'],
      reply: '<p>Hi there! \uD83D\uDC4B Thanks for reaching out.</p><p>Tell us what you need help with: SEO, AI search visibility (AEO/GEO), a new website, or paid ads. We will point you in the right direction.</p>',
      chips: ['seo', 'web', 'ppc', 'pricing']
    },
    {
      id: 'pricing',
      label: 'Pricing / quote',
      keywords: ['price', 'pricing', 'cost', 'budget', 'package', 'how much', 'rate', 'fee', 'charge', 'quote', 'quotation', 'plan', '\u09A6\u09BE\u09AE', '\u0996\u09B0\u099A', '\u09AA\u09CD\u09AF\u09BE\u0995\u09C7\u099C', '\u099F\u09BE\u0995\u09BE'],
      reply: '<p><strong>Pricing depends on scope.</strong> A local business needs a very different plan from a multi-country ecommerce store.</p><p>Here is how we quote:</p><ul><li>Short call or chat to understand your goals</li><li>Quick review of your website and competitors</li><li>A written quote with deliverables and timeline</li></ul><p>Send us your website URL on WhatsApp and we will prepare a quote.</p>',
      chips: ['audit', 'timeline']
    },
    {
      id: 'audit',
      label: 'Free SEO / website audit',
      keywords: ['audit', 'check my site', 'check my website', 'review my', 'analyze', 'analysis', 'free audit', 'website check'],
      reply: '<p><strong>Happy to review your site.</strong> \uD83D\uDD0D</p><p>We look at crawling and indexing, page speed and Core Web Vitals, on-page SEO, content gaps, and how visible you are in AI answers.</p><p>Share your website URL and main target market on WhatsApp to get started.</p>',
      chips: ['seo', 'technical']
    },
    {
      id: 'aeo',
      label: 'AEO / GEO / AI search',
      keywords: ['aeo', 'geo', 'ai search', 'chatgpt', 'ai overview', 'llm', 'perplexity', 'gemini', 'copilot', 'generative', 'answer engine', 'ai visibility', 'cited'],
      reply: '<p><strong>AEO and GEO help your brand appear in AI-generated answers</strong> from Google AI Overviews, ChatGPT, Perplexity, and Gemini.</p><p>Our work covers entity and schema setup, quotable answer-first content, brand mentions, and tracking where AI tools cite you.</p><p><a href="/pages/services-aeo-optimization">AEO service</a> \u00B7 <a href="/pages/services-geo-optimization">GEO service</a></p>',
      chips: ['seo', 'audit']
    },
    {
      id: 'local',
      label: 'Local SEO',
      keywords: ['local', 'google business', 'gbp', 'google maps', 'map pack', 'near me', 'gmb', 'citations', 'reviews'],
      reply: '<p><strong>Local SEO helps nearby customers find you</strong> on Google Maps and in "near me" searches.</p><p>Start with the basics: is your Google Business Profile category correct, are your phone, hours and website link current, and does your website match those details? Then we work on location pages, citations, reviews, and local content.</p><p><a href="/pages/services-local-seo">See our Local SEO service</a></p>',
      chips: ['pricing', 'timeline']
    },
    {
      id: 'technical',
      label: 'Technical SEO / website speed',
      keywords: ['technical', 'speed', 'slow', 'core web vitals', 'cwv', 'lcp', 'inp', 'cls', 'index', 'crawl', 'sitemap', 'schema', 'redirect', 'migration', 'ttfb', 'not showing on google'],
      reply: '<p><strong>Technical SEO fixes the issues that stop Google from crawling, rendering, and ranking your pages.</strong></p><p>Common fixes: indexing errors, slow pages, Core Web Vitals, broken redirects, duplicate content, and structured data.</p><p><a href="/pages/services-technical-seo">See our Technical SEO service</a></p>',
      chips: ['audit', 'web']
    },
    {
      id: 'ecommerce',
      label: 'Ecommerce SEO',
      keywords: ['ecommerce', 'e-commerce', 'online store', 'shop', 'woocommerce', 'product pages', 'category pages'],
      reply: '<p><strong>Ecommerce SEO focuses on category and product pages</strong>, site structure, product schema, and faceted navigation so search engines index the right pages.</p><p><a href="/pages/ecommerce-seo-services">See our Ecommerce SEO service</a></p>',
      chips: ['pricing', 'web']
    },
    {
      id: 'seo',
      label: 'SEO services',
      keywords: ['seo', 'rank', 'ranking', 'google', 'organic', 'keyword', 'traffic', 'backlink', 'on-page', 'off-page', 'search engine', '\u098F\u09B8\u0987\u0993', '\u09B0\u200D\u09CD\u09AF\u09BE\u0999\u09CD\u0995'],
      reply: '<p><strong>Our SEO work covers technical SEO, on-page optimization, content, and links</strong>, all mapped to the searches your buyers actually make.</p><p>We serve local businesses, ecommerce stores, and service companies across 20+ markets.</p><p><a href="/pages/services-seo">See our SEO services</a></p>',
      chips: ['local', 'aeo', 'pricing']
    },
    {
      id: 'web',
      label: 'Website design / development',
      keywords: ['website', 'web design', 'web development', 'wordpress', 'shopify', 'redesign', 'landing page', 'develop', 'build a site', 'new site', '\u0993\u09AF\u09BC\u09C7\u09AC\u09B8\u09BE\u0987\u099F'],
      reply: '<p><strong>We design and build fast, SEO-ready websites</strong> on WordPress, Shopify, or custom code.</p><p>Every build includes mobile-first design, clean structure for SEO, speed optimization, and conversion tracking.</p><p><a href="/pages/services-web-dev">See our web development service</a></p>',
      chips: ['pricing', 'technical']
    },
    {
      id: 'creative',
      label: 'Video editing / graphic design',
      keywords: ['video editing', 'video edit', 'edit video', 'graphic design', 'graphics', 'logo', 'banner', 'poster', 'thumbnail', 'reels', 'motion graphics', 'flyer'],
      reply: '<p><strong>Yes, our team also handles video editing and graphic design</strong>, so your ads, social posts, and website visuals stay consistent with your brand.</p><p>Tell us what you need (reels, ad creatives, banners, or a logo) and where it will be used, and we will send a quote.</p>',
      chips: ['ppc', 'social', 'pricing']
    },
    {
      id: 'ppc',
      label: 'PPC / paid ads',
      keywords: ['ppc', 'google ads', 'adwords', 'facebook ads', 'meta ads', 'instagram ads', 'tiktok ads', 'linkedin ads', 'ads', 'campaign', 'roas', 'cpc', 'remarketing', '\u09AC\u09BF\u099C\u09CD\u099E\u09BE\u09AA\u09A8'],
      reply: '<p><strong>We run Google Ads and Meta Ads campaigns</strong> with proper conversion tracking, so every dollar is tied to leads or sales.</p><p>Setup includes keyword and audience research, ad copy, landing page review, and ongoing optimization.</p><p><a href="/pages/services-ppc-ads">See our PPC service</a></p>',
      chips: ['pricing', 'social']
    },
    {
      id: 'social',
      label: 'Social media marketing',
      keywords: ['social media', 'facebook page', 'instagram', 'tiktok', 'linkedin', 'content calendar', 'smm'],
      reply: '<p><strong>Our social media service covers strategy, content planning, and paid social</strong> on Facebook, Instagram, LinkedIn, and TikTok.</p><p><a href="/pages/services-social-media">See our social media service</a></p>',
      chips: ['ppc', 'creative', 'pricing']
    },
    {
      id: 'timeline',
      label: 'Timeline / results',
      keywords: ['how long', 'timeline', 'results', 'when will', 'how soon', 'time frame', 'months', 'guarantee'],
      reply: '<p><strong>Most SEO clients see measurable ranking movement within 3 to 6 months.</strong></p><p>The timeline depends on your current site authority, competition, and how fast fixes are implemented. Paid ads can start bringing traffic within days of launch.</p><p>We do not promise guaranteed rankings. We report progress monthly with clear metrics.</p>',
      chips: ['pricing', 'audit']
    },
    {
      id: 'about',
      label: 'About A1 Technovation',
      keywords: ['who are you', 'about', 'experience', 'company', 'agency', 'clients', 'team', 'trust', 'portfolio', 'case study', 'where are you', 'location', 'office', 'address', 'bangladesh', 'dhaka'],
      reply: '<p><strong>A1 Technovation is a digital growth agency based in Dhaka, Bangladesh</strong>, led by founder and CEO Likhon Ahmed.</p><p>Since 2018, our team of 15+ specialists has worked with 150+ clients across 20+ markets on SEO, AI search, web development, paid ads, video, and design.</p><p><a href="/pages/about">About us</a> \u00B7 <a href="/pages/portfolio">Portfolio</a></p>',
      chips: ['seo', 'contact']
    },
    {
      id: 'hours',
      label: 'Office hours',
      keywords: ['hours', 'open', 'available', 'working time', 'office time', 'weekend', 'sunday', 'saturday'],
      reply: '__HOURS__',
      chips: ['contact']
    },
    {
      id: 'contact',
      label: 'Talk to a person',
      keywords: ['human', 'person', 'agent', 'real person', 'call', 'talk', 'speak', 'phone', 'number', 'email', 'contact', 'meeting', 'consultation', 'whatsapp', 'telegram'],
      reply: '<p><strong>Sure, let us connect you with a strategist.</strong></p><p>\uD83D\uDCF1 WhatsApp: ' + WA_DISPLAY_PHONE + '<br>\u2708\uFE0F Telegram: @' + TG_USERNAME + '<br>\u2709\uFE0F Email: <a href="mailto:' + EMAIL + '">' + EMAIL + '</a></p><p>Tap a button below to continue the chat.</p>',
      chips: []
    }
  ];

  var CHIP_LABELS = {
    seo: '\uD83D\uDCC8 SEO services',
    local: '\uD83D\uDCCD Local SEO',
    aeo: '\uD83E\uDD16 AI search (AEO / GEO)',
    technical: '\u26A1 Technical SEO & speed',
    web: '\uD83D\uDCBB Website design',
    ppc: '\uD83C\uDFAF Google & Meta Ads',
    social: '\uD83D\uDCE3 Social media',
    pricing: '\uD83D\uDCB0 Pricing & quote',
    timeline: '\u23F1\uFE0F How long does it take?',
    audit: '\uD83D\uDD0D Free website review',
    contact: '\uD83D\uDC64 Talk to a person',
    ecommerce: '\uD83D\uDED2 Ecommerce SEO',
    creative: '\uD83C\uDFAC Video & graphic design'
  };

  var START_CHIPS = ['seo', 'aeo', 'web', 'ppc', 'pricing', 'contact'];

  /* ------------------------------------------------------------------ */
  /* HELPERS                                                             */
  /* ------------------------------------------------------------------ */
  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function findIntent(id) {
    for (var i = 0; i < INTENTS.length; i++) {
      if (INTENTS[i].id === id) return INTENTS[i];
    }
    return null;
  }

  function matchIntent(text) {
    var t = ' ' + text.toLowerCase().replace(/[^\p{L}\p{M}\p{N}\s'-]/gu, ' ').replace(/\s+/g, ' ') + ' ';
    var best = null;
    var bestScore = 0;
    INTENTS.forEach(function (intent, index) {
      var score = 0;
      intent.keywords.forEach(function (kw) {
        var k = kw.toLowerCase();
        // Whole-word match for short Latin keywords, substring for phrases and Bengali
        var hit = (k.length <= 4 && /^[a-z]+$/.test(k)) ? t.indexOf(' ' + k + ' ') !== -1 : t.indexOf(k) !== -1;
        if (hit) score += k.split(' ').length + 1;
      });
      // Greeting only wins when nothing else matches
      if (intent.id === 'greeting' && score > 0) score = 0.5;
      // Strict ">" means earlier intents win ties (more specific ones are listed first)
      if (score > bestScore) {
        bestScore = score;
        best = intent;
      }
    });
    return best;
  }

  function dhakaNow() {
    try {
      var parts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Dhaka', weekday: 'short', hour: 'numeric', hour12: false
      }).formatToParts(new Date());
      var map = {};
      parts.forEach(function (p) { map[p.type] = p.value; });
      var days = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
      return { day: days[map.weekday], hour: parseInt(map.hour, 10) % 24 };
    } catch (e) {
      return null;
    }
  }

  function isOfficeOpen() {
    var now = dhakaNow();
    if (!now) return true;
    var h = OFFICE_HOURS[now.day];
    return !!h && now.hour >= h[0] && now.hour < h[1];
  }

  function hoursReply() {
    var status = isOfficeOpen()
      ? '<p>\uD83D\uDFE2 <strong>We are in the office right now</strong>, so expect a quick reply on WhatsApp or Telegram.</p>'
      : '<p>\uD83C\uDF19 <strong>Our office is closed right now</strong>, but send your message anyway. We reply first thing next working day.</p>';
    return status + '<p>Mon to Fri: 9 AM to 7 PM<br>Saturday: 10 AM to 4 PM<br>(Bangladesh time, GMT+6)</p>';
  }

  function isMobile() {
    return /Android|iPhone|iPad|iPod|IEMobile|Opera Mini/i.test(navigator.userAgent);
  }

  function copyText(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
      }
    } catch (e) { /* fall through */ }
    try {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
    } catch (e2) { /* ignore */ }
    return Promise.resolve();
  }

  /* ------------------------------------------------------------------ */
  /* BUILD THE WIDGET                                                    */
  /* ------------------------------------------------------------------ */
  function ensureStyles() {
    if (!document.getElementById('wa-chat-stylesheet') && !document.querySelector('link[href*="whatsapp-chat.css"]')) {
      var link = document.createElement('link');
      link.id = 'wa-chat-stylesheet';
      link.rel = 'stylesheet';
      link.href = '/css/whatsapp-chat.css?v=3.0';
      document.head.appendChild(link);
    }
  }

  function initChat() {
    ensureStyles();
    if (document.getElementById('waChatRoot')) return;

    var root = document.createElement('div');
    root.id = 'waChatRoot';
    root.className = 'wa-chat-root not-prose';
    root.innerHTML = `
      <div class="wa-trigger-wrap" id="waTriggerWrap">
        <div class="wa-tooltip-pill" id="waTooltipPill" role="status" aria-live="polite">
          <i class="fab fa-whatsapp text-emerald-500 text-sm"></i>
          <span>Questions? Get an instant answer</span>
          <button type="button" class="wa-tooltip-close" id="waTooltipClose" aria-label="Dismiss chat tooltip">&times;</button>
        </div>
        <button type="button" class="wa-trigger-btn" id="waTriggerBtn" aria-label="Open live chat" aria-expanded="false" aria-controls="waChatWindow">
          <i class="fab fa-whatsapp"></i>
          <span class="wa-status-dot" title="Support"></span>
          <span class="wa-notify-badge" id="waNotifyBadge">1</span>
        </button>
      </div>

      <div class="wa-chat-window" id="waChatWindow" role="dialog" aria-modal="true" aria-labelledby="waChatHeading" aria-hidden="true">
        <div class="wa-chat-header">
          <div class="wa-header-brand">
            <div class="wa-avatar-wrap">
              <img src="/assets/images/CEO%20of%20A1%20Technovation.webp" alt="Likhon Ahmed, Founder of A1 Technovation" class="wa-avatar-img" />
              <span class="wa-avatar-dot"></span>
            </div>
            <div class="wa-header-meta">
              <h4 id="waChatHeading">A1 Technovation</h4>
              <p id="waStatusLine"><span class="wa-pulse-dot"></span> SEO, AEO &amp; Growth Team</p>
            </div>
          </div>
          <div class="wa-header-actions">
            <button type="button" class="wa-close-btn" id="waCloseBtn" aria-label="Close chat window">&times;</button>
          </div>
        </div>

        <div class="wa-chat-body" id="waChatBody" aria-live="polite">
          <div class="wa-time-stamp">Today</div>
        </div>

        <div class="wa-chat-footer">
          <form id="waChatForm" class="wa-input-row" onsubmit="return false;">
            <input type="text" id="waChatInput" class="wa-input-field" placeholder="Type your question..." autocomplete="off" maxlength="500" aria-label="Type your question" />
            <button type="submit" class="wa-send-btn" id="waSendBtn" aria-label="Send">
              <i class="fas fa-paper-plane"></i>
            </button>
          </form>
          <div class="wa-handoff-bar">
            <button type="button" class="wa-handoff-mini wa-handoff-mini--wa" id="waFooterWa"><i class="fab fa-whatsapp"></i> WhatsApp</button>
            <button type="button" class="wa-handoff-mini wa-handoff-mini--tg" id="waFooterTg"><i class="fab fa-telegram"></i> Telegram</button>
          </div>
        </div>
      </div>
    `;
    document.body.appendChild(root);

    // Telegram floating button (sits above the chat button)
    var tgWrap = document.createElement('div');
    tgWrap.className = 'tg-trigger-wrap wa-chat-root not-prose';
    tgWrap.id = 'tgTriggerWrap';
    tgWrap.innerHTML = `
      <div class="tg-tooltip-pill" id="tgTooltipPill">
        <i class="fab fa-telegram text-sky-500 text-sm"></i>
        <span>Message us on Telegram!</span>
      </div>
      <a href="https://t.me/${TG_USERNAME}" target="_blank" rel="noopener noreferrer"
         class="tg-trigger-btn" id="tgTriggerBtn" aria-label="Open Telegram chat">
        <i class="fab fa-telegram"></i>
      </a>
    `;
    document.body.appendChild(tgWrap);

    bindEvents();
  }

  /* ------------------------------------------------------------------ */
  /* BEHAVIOR                                                            */
  /* ------------------------------------------------------------------ */
  function bindEvents() {
    var triggerBtn = document.getElementById('waTriggerBtn');
    var chatWindow = document.getElementById('waChatWindow');
    var closeBtn = document.getElementById('waCloseBtn');
    var tooltipPill = document.getElementById('waTooltipPill');
    var tooltipClose = document.getElementById('waTooltipClose');
    var notifyBadge = document.getElementById('waNotifyBadge');
    var chatForm = document.getElementById('waChatForm');
    var chatInput = document.getElementById('waChatInput');
    var chatBody = document.getElementById('waChatBody');
    var statusLine = document.getElementById('waStatusLine');

    var isOpen = false;
    var started = false;
    var busy = false;
    var lastQuestion = '';
    var lastTopic = 'General inquiry';

    if (statusLine) {
      statusLine.innerHTML = isOfficeOpen()
        ? '<span class="wa-pulse-dot"></span> Online now \u2022 Replies in minutes'
        : '<span class="wa-pulse-dot wa-pulse-dot--away"></span> Away \u2022 Instant answers below';
    }

    function scrollDown() {
      chatBody.scrollTop = chatBody.scrollHeight;
    }

    function addAgentBubble(html) {
      var b = document.createElement('div');
      b.className = 'wa-bubble-agent';
      b.innerHTML = html + '<span class="wa-bubble-time">Auto-reply \u2022 just now</span>';
      chatBody.appendChild(b);
      scrollDown();
      return b;
    }

    function addUserBubble(text) {
      var b = document.createElement('div');
      b.className = 'wa-bubble-user';
      b.innerHTML = '<p>' + escapeHtml(text) + '</p>';
      chatBody.appendChild(b);
      scrollDown();
    }

    function showTyping() {
      var t = document.createElement('div');
      t.className = 'wa-typing';
      t.id = 'waTyping';
      t.innerHTML = '<span></span><span></span><span></span>';
      chatBody.appendChild(t);
      scrollDown();
    }

    function hideTyping() {
      var t = document.getElementById('waTyping');
      if (t) t.parentNode.removeChild(t);
    }

    function removeOldChips() {
      var old = chatBody.querySelectorAll('.wa-chips-wrap');
      old.forEach(function (el) { el.parentNode.removeChild(el); });
    }

    function addChips(ids, title) {
      removeOldChips();
      if (!ids || !ids.length) return;
      var wrap = document.createElement('div');
      wrap.className = 'wa-chips-wrap';
      wrap.innerHTML = '<span class="wa-chips-title">' + (title || 'You can also ask about:') + '</span>';
      ids.forEach(function (id) {
        if (!CHIP_LABELS[id]) return;
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'wa-chip-btn';
        btn.setAttribute('data-intent', id);
        btn.innerHTML = '<span>' + CHIP_LABELS[id] + '</span><i class="fas fa-chevron-right"></i>';
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          handleQuestion(CHIP_LABELS[id].replace(/^[^\w]+/u, '').trim(), id);
        });
        wrap.appendChild(btn);
      });
      chatBody.appendChild(wrap);
      scrollDown();
    }

    function addHandoff() {
      var old = chatBody.querySelectorAll('.wa-handoff');
      old.forEach(function (el) { el.parentNode.removeChild(el); });
      var h = document.createElement('div');
      h.className = 'wa-handoff';
      h.innerHTML =
        '<button type="button" class="wa-handoff-btn wa-handoff-btn--wa"><i class="fab fa-whatsapp"></i> Continue on WhatsApp</button>' +
        '<button type="button" class="wa-handoff-btn wa-handoff-btn--tg"><i class="fab fa-telegram"></i> Telegram</button>';
      h.querySelector('.wa-handoff-btn--wa').addEventListener('click', function (e) { e.stopPropagation(); goWhatsApp(); });
      h.querySelector('.wa-handoff-btn--tg').addEventListener('click', function (e) { e.stopPropagation(); goTelegram(); });
      chatBody.appendChild(h);
      scrollDown();
    }

    function buildHandoffMessage() {
      var lines = ['Hi A1 Technovation!'];
      if (lastQuestion) {
        lines.push('My question: ' + lastQuestion);
      } else {
        lines.push('I would like to talk about growing my business online.');
      }
      if (lastTopic) lines.push('Topic: ' + lastTopic);
      lines.push('Page: ' + window.location.href.split('#')[0]);
      return lines.join('\n');
    }

    function trackEvent(name) {
      try {
        if (typeof window.gtag === 'function') window.gtag('event', name, { event_category: 'live_chat', event_label: lastTopic });
        if (Array.isArray(window.dataLayer)) window.dataLayer.push({ event: name, chat_topic: lastTopic });
      } catch (e) { /* ignore */ }
    }

    function goWhatsApp() {
      var url = 'https://wa.me/' + WA_PHONE + '?text=' + encodeURIComponent(buildHandoffMessage());
      trackEvent('chat_whatsapp_click');
      if (isMobile()) {
        window.location.href = url;
      } else {
        window.open(url, '_blank', 'noopener,noreferrer');
      }
    }

    function goTelegram() {
      var msg = buildHandoffMessage();
      trackEvent('chat_telegram_click');
      copyText(msg).then(function () {
        addAgentBubble('<p>\uD83D\uDCCB Your message is copied. <strong>Paste it in Telegram</strong> and hit send.</p>');
      });
      var url = 'https://t.me/' + TG_USERNAME;
      setTimeout(function () {
        if (isMobile()) {
          window.location.href = url;
        } else {
          window.open(url, '_blank', 'noopener,noreferrer');
        }
      }, 250);
    }

    function replyFor(text, forcedIntentId) {
      var intent = forcedIntentId ? findIntent(forcedIntentId) : matchIntent(text);
      var hasBengali = /[\u0980-\u09FF]/.test(text);

      if (!intent) {
        lastTopic = 'Other question';
        return {
          html: '<p>Good question. A strategist from our team will answer that one personally.</p><p>Tap <strong>Continue on WhatsApp</strong> and your question will be sent with it, so you do not need to type it again.</p>' +
            (hasBengali ? '<p>\u0986\u09AE\u09BE\u09A6\u09C7\u09B0 \u099F\u09BF\u09AE \u09AC\u09BE\u0982\u09B2\u09BE\u09AF\u09BC\u0993 \u0995\u09A5\u09BE \u09AC\u09B2\u09C7\u0964 \uD83D\uDE42</p>' : ''),
          chips: START_CHIPS,
          handoff: true
        };
      }

      lastTopic = intent.label;
      var html = intent.reply === '__HOURS__' ? hoursReply() : intent.reply;
      if (hasBengali) html += '<p>\u0986\u09AE\u09BE\u09A6\u09C7\u09B0 \u099F\u09BF\u09AE \u09AC\u09BE\u0982\u09B2\u09BE\u09AF\u09BC\u0993 \u0995\u09A5\u09BE \u09AC\u09B2\u09C7\u0964 WhatsApp-\u098F \u09AC\u09BE\u0982\u09B2\u09BE\u09AF\u09BC \u09B2\u09BF\u0996\u09C1\u09A8\u0964 \uD83D\uDE42</p>';
      return {
        html: html,
        chips: intent.chips,
        handoff: intent.id !== 'greeting'
      };
    }

    function handleQuestion(text, forcedIntentId) {
      text = (text || '').trim();
      if (!text || busy) return;
      busy = true;
      if (!forcedIntentId || forcedIntentId !== 'contact') lastQuestion = text.slice(0, 300);
      removeOldChips();
      addUserBubble(text);
      trackEvent('chat_question');
      showTyping();
      setTimeout(function () {
        hideTyping();
        var r = replyFor(text, forcedIntentId);
        addAgentBubble(r.html);
        if (r.handoff) addHandoff();
        addChips(r.chips);
        busy = false;
      }, TYPING_DELAY_MS);
    }

    function startConversation() {
      if (started) return;
      started = true;
      addAgentBubble(
        '<p><strong>\uD83D\uDC4B Hi! Welcome to A1 Technovation.</strong></p>' +
        '<p>Ask us anything about SEO, AI search visibility, websites, or ads. You will get an instant answer here, and you can continue with our team on WhatsApp or Telegram anytime.</p>'
      );
      addChips(START_CHIPS, 'Popular questions:');
    }

    function setFloatersHidden(hidden) {
      var tg = document.getElementById('tgTriggerWrap');
      var scrollBtn = document.querySelector('.scroll-top');
      [tg, scrollBtn].forEach(function (el) {
        if (!el) return;
        el.style.opacity = hidden ? '0' : '';
        el.style.pointerEvents = hidden ? 'none' : '';
      });
    }

    function openChat() {
      isOpen = true;
      chatWindow.classList.add('is-open');
      chatWindow.setAttribute('aria-hidden', 'false');
      triggerBtn.setAttribute('aria-expanded', 'true');
      if (notifyBadge) notifyBadge.style.display = 'none';
      if (tooltipPill) tooltipPill.style.display = 'none';
      setFloatersHidden(true);
      startConversation();
      trackEvent('chat_open');
      if (!isMobile()) {
        setTimeout(function () { if (chatInput) chatInput.focus(); }, 150);
      }
    }

    function closeChat() {
      isOpen = false;
      chatWindow.classList.remove('is-open');
      chatWindow.setAttribute('aria-hidden', 'true');
      triggerBtn.setAttribute('aria-expanded', 'false');
      setFloatersHidden(false);
    }

    var tgTooltip = document.getElementById('tgTooltipPill');
    if (tgTooltip) {
      document.addEventListener('click', function () { tgTooltip.style.display = 'none'; }, { once: true });
    }

    triggerBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (isOpen) { closeChat(); } else { openChat(); }
    });

    if (tooltipPill) {
      tooltipPill.addEventListener('click', function (e) { e.stopPropagation(); openChat(); });
    }
    if (tooltipClose) {
      tooltipClose.addEventListener('click', function (e) { e.stopPropagation(); tooltipPill.style.display = 'none'; });
    }
    closeBtn.addEventListener('click', function (e) { e.stopPropagation(); closeChat(); });

    // Clicks inside the window must not close it (chips are re-rendered, so check by ancestry)
    chatWindow.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', function () { if (isOpen) closeChat(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen) closeChat(); });

    chatForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = chatInput.value;
      chatInput.value = '';
      handleQuestion(v);
    });

    document.getElementById('waFooterWa').addEventListener('click', function (e) { e.stopPropagation(); goWhatsApp(); });
    document.getElementById('waFooterTg').addEventListener('click', function (e) { e.stopPropagation(); goTelegram(); });

    // Allow any element on the site to open the chat: <a href="#chat" data-open-chat>
    document.addEventListener('click', function (e) {
      var opener = e.target.closest && e.target.closest('[data-open-chat]');
      if (opener) { e.preventDefault(); e.stopPropagation(); openChat(); }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initChat);
  } else {
    initChat();
  }
})();

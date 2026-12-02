/* =================================================================
   A1 TECHNOVATION — Main JavaScript 2025
================================================================= */

document.addEventListener('DOMContentLoaded', () => {

  /* ── NAVBAR ─────────────────────────────────────────────────── */
  const navbar = document.querySelector('.navbar');
  const mobileToggle = document.querySelector('.mobile-toggle');
  const mobileMenu   = document.querySelector('.mobile-menu');
  const desktopServicesItem = document.querySelector('.navbar .nav-item');
  const desktopServicesLink = desktopServicesItem?.querySelector('.nav-link[href$="/pages/services"], .nav-link[href$="pages/services"], .nav-link[href$="services"]');
  const mobileServicesGroup = document.querySelector('.mobile-menu-group');
  const mobileServicesLink = mobileServicesGroup?.querySelector('.mobile-menu-link[href$="/pages/services"], .mobile-menu-link[href$="pages/services"], .mobile-menu-link[href$="services"]');
  const mobileSubmenu = mobileServicesGroup?.querySelector('.mobile-submenu');

  if (navbar) {
    const onScroll = () => {
      navbar.classList.toggle('scrolled', window.scrollY > 20);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  if (mobileToggle && mobileMenu) {
    let lastScrollY = 0;

    const open = () => {
      lastScrollY = window.scrollY;
      mobileMenu.classList.add('open');
      mobileToggle.classList.add('open');
      mobileToggle.setAttribute('aria-expanded', 'true');
      mobileToggle.setAttribute('aria-label', 'Close menu');
      mobileMenu.setAttribute('aria-hidden', 'false');
      document.body.classList.add('menu-open');
      document.body.style.top = `-${lastScrollY}px`;
      document.body.style.position = 'fixed';
      document.body.style.width = '100%';
      if (mobileServicesGroup?.classList.contains('current')) {
        mobileServicesGroup.classList.add('open');
      }
    };
    const close = ({ restoreFocus = false, restoreScroll = true } = {}) => {
      mobileMenu.classList.remove('open');
      mobileToggle.classList.remove('open');
      mobileToggle.setAttribute('aria-expanded', 'false');
      mobileToggle.setAttribute('aria-label', 'Open menu');
      mobileMenu.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('menu-open');
      document.body.style.position = '';
      document.body.style.top = '';
      document.body.style.width = '';
      if (restoreScroll) window.scrollTo(0, lastScrollY);
      if (restoreFocus) mobileToggle.focus({ preventScroll: true });
    };

    if (mobileServicesLink && mobileServicesGroup && mobileSubmenu) {
      mobileServicesLink.setAttribute('aria-expanded', mobileServicesGroup.classList.contains('current') ? 'true' : 'false');
      mobileServicesLink.setAttribute('aria-controls', 'mobileServicesSubmenu');
      mobileSubmenu.id = mobileSubmenu.id || 'mobileServicesSubmenu';
      mobileServicesLink.addEventListener('click', (e) => {
        if (window.innerWidth <= 1024) {
          e.preventDefault();
          const willOpen = !mobileServicesGroup.classList.contains('open');
          mobileServicesGroup.classList.toggle('open', willOpen);
          mobileServicesLink.setAttribute('aria-expanded', String(willOpen));
        }
      });
    }

    mobileToggle.addEventListener('click', () => mobileMenu.classList.contains('open') ? close({ restoreFocus: true }) : open());
    mobileMenu.querySelectorAll('.mobile-menu-link').forEach(l => {
      if (l === mobileServicesLink) return;
      l.addEventListener('click', () => close());
    });
    mobileMenu.querySelectorAll('.mobile-submenu-link').forEach(l => l.addEventListener('click', () => close()));
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && mobileMenu.classList.contains('open')) close({ restoreFocus: true });
    });
    window.addEventListener('resize', () => {
      if (window.innerWidth > 1024 && mobileMenu.classList.contains('open')) close();
    });
    close({ restoreScroll: false });
  }

  /* Active nav link */
  const navLinks = document.querySelectorAll('.nav-link, .mobile-menu-link, .mobile-submenu-link');
  const page = location.pathname.replace(/\/$/, '').split('/').pop() || '';
  const isHome = page === '';
  const isServiceSection = page === 'services' || page.startsWith('services-') || page.startsWith('seo-services-');
  navLinks.forEach(l => {
    const href = (l.getAttribute('href') || '').replace(/\/$/, '').split('/').pop();
    if (href === page || (isHome && href === '')) {
      l.classList.add('active');
      l.setAttribute('aria-current', 'page');
    }
  });
  if (isServiceSection) {
    desktopServicesItem?.classList.add('current');
    desktopServicesLink?.classList.add('active');
    desktopServicesLink?.setAttribute('aria-current', 'page');
    mobileServicesGroup?.classList.add('current');
    mobileServicesLink?.classList.add('active');
    mobileServicesLink?.setAttribute('aria-current', 'page');
    mobileServicesLink?.setAttribute('aria-expanded', 'true');
  }

  /* ── CTA CURSOR FX ─────────────────────────────────────────── */
  const canUseCursorFx =
    window.matchMedia('(hover: hover) and (pointer: fine)').matches &&
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (canUseCursorFx) {
    document.body.classList.add('cursor-fx-enabled');

    const cursorFx = document.createElement('div');
    cursorFx.className = 'cursor-fx';
    cursorFx.setAttribute('aria-hidden', 'true');
    document.body.appendChild(cursorFx);

    const ctaSelector = [
      '.btn',
      '.nav-cta',
      '.article-cta-button',
      '.site-search-submit',
      'button:not(.mobile-toggle):not(.testi-nav):not(.scroll-top)',
      'a[href]:not(.navbar-logo):not(.footer-logo):not(.f-social):not(.nav-link):not(.mobile-menu-link):not(.mobile-submenu-link)'
    ].join(', ');

    const ctaTargets = Array.from(document.querySelectorAll(ctaSelector)).filter((el) => !el.closest('.mobile-menu.open'));

    let orbX = window.innerWidth / 2;
    let orbY = window.innerHeight / 2;
    let pointerX = orbX;
    let pointerY = orbY;
    let orbFrame = null;

    const animateOrb = () => {
      orbX += (pointerX - orbX) * 0.22;
      orbY += (pointerY - orbY) * 0.22;
      cursorFx.style.left = `${orbX}px`;
      cursorFx.style.top = `${orbY}px`;

      if (Math.abs(pointerX - orbX) > 0.15 || Math.abs(pointerY - orbY) > 0.15) {
        orbFrame = window.requestAnimationFrame(animateOrb);
      } else {
        orbFrame = null;
      }
    };

    document.addEventListener('pointermove', (event) => {
      cursorFx.classList.add('is-visible');
      pointerX = event.clientX;
      pointerY = event.clientY;
      if (!orbFrame) orbFrame = window.requestAnimationFrame(animateOrb);
    }, { passive: true });

    document.addEventListener('pointerleave', () => {
      cursorFx.classList.remove('is-visible', 'is-active');
    });

    ctaTargets.forEach((target) => {
      target.addEventListener('pointerenter', () => {
        cursorFx.classList.add('is-active');
        target.classList.add('is-cta-hover');
      });

      target.addEventListener('pointerleave', () => {
        cursorFx.classList.remove('is-active');
        target.classList.remove('is-cta-hover');
        target.style.removeProperty('--fx-x');
        target.style.removeProperty('--fx-y');
        target.style.removeProperty('transform');
      });

      target.addEventListener('pointermove', (event) => {
        const rect = target.getBoundingClientRect();
        const x = event.clientX - rect.left;
        const y = event.clientY - rect.top;
        const rotateX = ((y / rect.height) - 0.5) * -4;
        const rotateY = ((x / rect.width) - 0.5) * 6;
        target.style.setProperty('--fx-x', `${x}px`);
        target.style.setProperty('--fx-y', `${y}px`);
        target.style.transform = `translateY(-2px) perspective(900px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) scale(1.01)`;
      }, { passive: true });
    });
  }

  /* ── SITE SEARCH ───────────────────────────────────────────── */
  const searchFallback = [
    { url: '/', title: 'Home', description: 'A1 Technovation digital marketing agency.' },
    { url: '/pages/services', title: 'Services', description: 'SEO, web design, PPC, and social media services.' },
    { url: '/pages/services-seo', title: 'SEO Services', description: 'Technical SEO, content, and authority growth.' },
    { url: '/pages/services-web-dev', title: 'Web Design and Development', description: 'Conversion-focused websites for growing businesses.' },
    { url: '/pages/portfolio', title: 'Portfolio', description: 'Selected A1 Technovation work and case studies.' },
    { url: '/pages/blog', title: 'Blog', description: 'Marketing, SEO, web design, and growth insights.' },
    { url: '/pages/tools', title: 'Tools', description: 'Free tools and software by A1 Technovation.' },
    { url: '/pages/contact', title: 'Contact', description: 'Contact A1 Technovation for a free consultation.' }
  ];

  const makeSearch = (variant = 'desktop') => {
    const wrap = document.createElement('form');
    wrap.className = `site-search site-search-${variant}`;
    wrap.setAttribute('role', 'search');
    wrap.innerHTML = `
      <label class="sr-only" for="site-search-${variant}">Search website</label>
      <i class="fas fa-search site-search-icon" aria-hidden="true"></i>
      <input id="site-search-${variant}" type="search" placeholder="Search" autocomplete="off" aria-label="Search website" />
      <button type="submit" class="site-search-submit" aria-label="Search"><i class="fas fa-arrow-right"></i></button>
      <div class="site-search-results" hidden></div>
    `;
    return wrap;
  };

  const desktopSearchHost = document.querySelector('.navbar-right');
  const mobileSearchHost = document.querySelector('.mobile-menu');
  if (desktopSearchHost && !desktopSearchHost.querySelector('.site-search')) {
    desktopSearchHost.prepend(makeSearch('desktop'));
  }
  if (mobileSearchHost && !mobileSearchHost.querySelector('.site-search')) {
    mobileSearchHost.prepend(makeSearch('mobile'));
  }

  const toLocalUrl = (value) => {
    try {
      const url = new URL(value, window.location.origin);
      if (url.hostname === window.location.hostname || url.hostname === 'a1technovation.com') {
        return `${url.pathname}${url.search}` || '/';
      }
      return value;
    } catch (_) {
      return value;
    }
  };
  const titleFromUrl = (url) => {
    const last = (url.replace(/\/$/, '').split('/').pop() || 'home').replace(/\.html$/i, '');
    return last.split('-').filter(Boolean).map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');
  };
  const cleanText = (value) => (value || '').replace(/\s+/g, ' ').trim();
  const escapeHtml = (value) => cleanText(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));

  let searchIndexPromise = null;
  const loadSearchIndex = async () => {
    if (searchIndexPromise) return searchIndexPromise;
    searchIndexPromise = (async () => {
      try {
        const sitemapResponse = await fetch('/sitemap.xml', { cache: 'force-cache' });
        if (!sitemapResponse.ok) throw new Error('Sitemap unavailable');
        const xml = await sitemapResponse.text();
        const doc = new DOMParser().parseFromString(xml, 'application/xml');
        const urls = Array.from(doc.querySelectorAll('loc'))
          .map(node => toLocalUrl(node.textContent || ''))
          .filter(Boolean)
          .filter(url => !url.includes('/admin/') && !url.includes('/assets/'))
          .slice(0, 140);

        const items = await Promise.all(urls.map(async (url) => {
          const fallback = { url, title: titleFromUrl(url), description: 'Open this page on A1 Technovation.', body: titleFromUrl(url) };
          try {
            const response = await fetch(url, { cache: 'force-cache' });
            if (!response.ok) return fallback;
            const html = await response.text();
            const page = new DOMParser().parseFromString(html, 'text/html');
            const title = cleanText(page.querySelector('title')?.textContent || fallback.title).replace(/\s*\|\s*A1.*$/i, '');
            const description = cleanText(page.querySelector('meta[name="description"]')?.getAttribute('content') || page.querySelector('h1')?.textContent || fallback.description);
            const body = cleanText(Array.from(page.querySelectorAll('h1,h2,h3,p,.nav-link,.mm-link,.mobile-menu-link')).slice(0, 80).map(node => node.textContent).join(' '));
            return { url, title, description, body };
          } catch (_) {
            return fallback;
          }
        }));

        return items.length ? items : searchFallback;
      } catch (_) {
        return searchFallback;
      }
    })();
    return searchIndexPromise;
  };

  document.querySelectorAll('.site-search').forEach(search => {
    const input = search.querySelector('input[type="search"]');
    const results = search.querySelector('.site-search-results');
    let timer = null;

    const closeResults = () => {
      results.hidden = true;
      results.innerHTML = '';
    };
    const renderResults = async () => {
      const query = cleanText(input.value).toLowerCase();
      if (query.length < 2) {
        closeResults();
        return;
      }

      results.hidden = false;
      results.innerHTML = '<div class="site-search-state">Searching...</div>';
      const terms = query.split(/\s+/).filter(Boolean);
      const index = await loadSearchIndex();
      const matches = index
        .map(item => {
          const haystack = `${item.title} ${item.description} ${item.body}`.toLowerCase();
          const score = terms.reduce((total, term) => total + (haystack.includes(term) ? 1 : 0) + (item.title.toLowerCase().includes(term) ? 2 : 0), 0);
          return { ...item, score };
        })
        .filter(item => item.score > 0)
        .sort((a, b) => b.score - a.score || a.title.localeCompare(b.title))
        .slice(0, 8);

      if (!matches.length) {
        results.innerHTML = '<div class="site-search-state">No matches found.</div>';
        return;
      }

      results.innerHTML = matches.map(item => `
        <a href="${escapeHtml(item.url)}" class="site-search-result">
          <strong>${escapeHtml(item.title)}</strong>
          <span>${escapeHtml(item.description)}</span>
        </a>
      `).join('');
    };

    input.addEventListener('input', () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(renderResults, 180);
    });
    input.addEventListener('focus', () => {
      if (input.value.trim().length >= 2) renderResults();
    });
    search.addEventListener('submit', async (event) => {
      event.preventDefault();
      await renderResults();
      const first = results.querySelector('.site-search-result');
      if (first) window.location.href = first.getAttribute('href');
    });
    document.addEventListener('click', (event) => {
      if (!search.contains(event.target)) closeResults();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeResults();
    });
  });

  /* Footer year */
  document.querySelectorAll('.f-copy').forEach(el => {
    el.textContent = `© ${new Date().getFullYear()} A1 Technovation. All rights reserved.`;
  });

  /* ── SCROLL-TO-TOP ───────────────────────────────────────────── */
  const scrollBtn = document.querySelector('.scroll-top');
  if (scrollBtn) {
    window.addEventListener('scroll', () => scrollBtn.classList.toggle('visible', window.scrollY > 250), { passive: true });
    scrollBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }

  /* ── REVEAL ANIMATIONS ──────────────────────────────────────── */
  const revealEls = document.querySelectorAll('.reveal,.reveal-l,.reveal-r,.reveal-s');
  if ('IntersectionObserver' in window && revealEls.length) {
    const io = new IntersectionObserver((entries) => {
      entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target) } });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    revealEls.forEach(el => io.observe(el));
  } else {
    revealEls.forEach(el => el.classList.add('in'));
  }

  /* ── COUNTER ANIMATION ──────────────────────────────────────── */
  const counters = document.querySelectorAll('[data-count]');
  if (counters.length) {
    const ease = t => t < 0.5 ? 4*t*t*t : 1 - Math.pow(-2*t+2,3)/2;
    const animateCounter = (el) => {
      const target = parseFloat(el.dataset.count);
      const suffix = el.dataset.suffix || '';
      const prefix = el.dataset.prefix || '';
      const decimals = el.dataset.decimals ? parseInt(el.dataset.decimals) : 0;
      const duration = 2000;
      let start = null;
      const step = (ts) => {
        if (!start) start = ts;
        const progress = Math.min((ts - start) / duration, 1);
        const val = target * ease(progress);
        el.textContent = prefix + val.toFixed(decimals) + suffix;
        if (progress < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    };
    const counterIO = new IntersectionObserver((entries) => {
      entries.forEach(e => { if (e.isIntersecting) { animateCounter(e.target); counterIO.unobserve(e.target) } });
    }, { threshold: 0.5 });
    counters.forEach(c => counterIO.observe(c));
  }

  /* ── FAQ ACCORDION ──────────────────────────────────────────── */
  document.querySelectorAll('.faq-item').forEach(item => {
    item.querySelector('.faq-q')?.addEventListener('click', () => {
      const isOpen = item.classList.contains('open');
      document.querySelectorAll('.faq-item.open').forEach(o => o.classList.remove('open'));
      if (!isOpen) item.classList.add('open');
    });
  });

  /* ── TESTIMONIAL CAROUSEL ──────────────────────────────────── */
  document.querySelectorAll('[data-carousel="testimonials"]').forEach(carousel => {
    const viewport = carousel.querySelector('.testi-viewport');
    const track = carousel.querySelector('.testi-track');
    const cards = Array.from(carousel.querySelectorAll('.testi-card'));
    const prev = carousel.querySelector('.testi-prev');
    const next = carousel.querySelector('.testi-next');
    const dotsWrap = carousel.querySelector('.testi-dots');
    if (!viewport || !track || !cards.length || !prev || !next || !dotsWrap) return;

    let activeIndex = 0;
    let dots = [];

    const getStep = () => {
      const first = cards[0];
      const second = cards[1];
      if (!first) return viewport.clientWidth;
      if (second) return second.offsetLeft - first.offsetLeft;
      return first.offsetWidth;
    };

    const getMaxIndex = () => {
      const step = getStep();
      if (!step) return 0;
      return Math.max(0, Math.round((viewport.scrollWidth - viewport.clientWidth) / step));
    };

    const scrollToIndex = (index) => {
      const maxIndex = getMaxIndex();
      activeIndex = Math.max(0, Math.min(index, maxIndex));
      viewport.scrollTo({ left: activeIndex * getStep(), behavior: 'smooth' });
      updateControls();
    };

    const buildDots = () => {
      const count = getMaxIndex() + 1;
      dotsWrap.innerHTML = '';
      dots = Array.from({ length: count }, (_, index) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'testi-dot';
        dot.setAttribute('aria-label', `Go to testimonial slide ${index + 1}`);
        dot.addEventListener('click', () => scrollToIndex(index));
        dotsWrap.appendChild(dot);
        return dot;
      });
    };

    const updateControls = () => {
      const step = getStep();
      const maxIndex = getMaxIndex();
      activeIndex = step ? Math.round(viewport.scrollLeft / step) : 0;
      activeIndex = Math.max(0, Math.min(activeIndex, maxIndex));
      prev.disabled = activeIndex === 0;
      next.disabled = activeIndex === maxIndex;
      dots.forEach((dot, index) => {
        dot.classList.toggle('active', index === activeIndex);
        dot.setAttribute('aria-current', index === activeIndex ? 'true' : 'false');
      });
    };

    prev.addEventListener('click', () => scrollToIndex(activeIndex - 1));
    next.addEventListener('click', () => scrollToIndex(activeIndex + 1));
    viewport.addEventListener('scroll', () => window.requestAnimationFrame(updateControls), { passive: true });
    viewport.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        scrollToIndex(activeIndex - 1);
      }
      if (e.key === 'ArrowRight') {
        e.preventDefault();
        scrollToIndex(activeIndex + 1);
      }
    });
    window.addEventListener('resize', () => {
      buildDots();
      scrollToIndex(activeIndex);
    });

    buildDots();
    updateControls();
  });

  /* ── PORTFOLIO FILTER ───────────────────────────────────────── */
  const filterBtns  = document.querySelectorAll('.f-btn');
  const portItems   = document.querySelectorAll('.port-card');
  if (filterBtns.length && portItems.length) {
    filterBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        filterBtns.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const cat = btn.dataset.filter;
        portItems.forEach(item => {
          const match = cat === 'all' || item.dataset.category === cat;
          item.style.transition = 'opacity .3s, transform .3s';
          item.style.opacity    = match ? '1' : '0';
          item.style.transform  = match ? 'scale(1)' : 'scale(0.95)';
          item.style.pointerEvents = match ? '' : 'none';
          setTimeout(() => { item.style.display = match ? '' : 'none' }, match ? 0 : 300);
          if (match) { setTimeout(() => { item.style.display = '' }, 0); setTimeout(() => { item.style.opacity = '1'; item.style.transform = 'scale(1)' }, 10) }
        });
      });
    });
  }

  /* ── CONTACT FORM ───────────────────────────────────────────── */
  const form = document.querySelector('#contact-form');
  if (form) {
    const formAlert = document.getElementById('contactFormAlert');
    const captchaPrompt = document.getElementById('contact-captcha-prompt');
    const captchaRefresh = document.getElementById('contact-captcha-refresh');
    const captchaTokenInput = document.getElementById('captcha_token');
    const captchaAnswerInput = document.getElementById('captcha_answer');
    const setFormAlert = (type, message) => {
      if (!formAlert) return;
      formAlert.hidden = !message;
      formAlert.className = `form-alert ${type}`;
      formAlert.textContent = message;
    };
    const clearFormAlert = () => {
      if (!formAlert) return;
      formAlert.hidden = true;
      formAlert.className = 'form-alert';
      formAlert.textContent = '';
    };
    const showErr = (id, msg) => {
      const el = document.getElementById(id + '-err');
      if (el) { el.textContent = msg; el.style.display = msg ? 'block' : 'none' }
      const fi = document.getElementById(id);
      if (fi) fi.style.borderColor = msg ? '#ef4444' : '';
    };
    const validate = () => {
      let ok = true;
      const name  = form.querySelector('#name')?.value.trim();
      const email = form.querySelector('#email')?.value.trim();
      const website = form.querySelector('#website')?.value.trim();
      const svc   = form.querySelector('#service')?.value;
      const msg   = form.querySelector('#message')?.value.trim();
      const captchaAnswer = captchaAnswerInput?.value.trim();
      const captchaToken = captchaTokenInput?.value.trim();
      const blockedEmailDomains = ['10minutemail.com', 'guerrillamail.com', 'mailinator.com', 'tempmail.com', 'temp-mail.org', 'yopmail.com', 'example.com', 'test.com', 'invalid.com'];
      const emailDomain = email?.split('@')[1]?.toLowerCase() || '';
      const hasBlockedEmailDomain = blockedEmailDomains.some(domain => emailDomain === domain || emailDomain.endsWith(`.${domain}`));
      if (!name || name.length < 2)        { showErr('name',    'Please enter your full name.'); ok = false } else showErr('name', '');
      if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showErr('email', 'Enter a valid email address.'); ok = false }
      else if (hasBlockedEmailDomain)      { showErr('email', 'Please use a real business or personal email address.'); ok = false }
      else showErr('email', '');
      if (website) {
        try {
          const parsedWebsite = new URL(website);
          const hostname = parsedWebsite.hostname.replace(/^www\./, '').toLowerCase();
          const blockedWebsiteDomains = ['example.com', 'test.com', 'localhost'];
          const blockedWebsite = blockedWebsiteDomains.some(domain => hostname === domain || hostname.endsWith(`.${domain}`));
          if (!['http:', 'https:'].includes(parsedWebsite.protocol) || !hostname.includes('.') || blockedWebsite) {
            showErr('website', 'Enter your real public website URL starting with https://');
            ok = false;
          } else {
            showErr('website', '');
          }
        } catch (_) {
          showErr('website', 'Enter a complete website URL starting with https://');
          ok = false;
        }
      } else showErr('website', '');
      if (!svc)                            { showErr('service', 'Please select a service.');      ok = false } else showErr('service', '');
      if (!msg || msg.length < 10)         { showErr('message', 'Message must be at least 10 characters.'); ok = false } else showErr('message', '');
      if ((msg?.match(/https?:\/\/|www\./gi) || []).length > 2) { showErr('message', 'Please remove extra links from your message.'); ok = false }
      if (!captchaAnswer)                  { showErr('captcha_answer', 'Please solve the security check.'); ok = false } else showErr('captcha_answer', '');
      if (!captchaToken)                   { showErr('captcha_answer', 'The security check is still loading. Please wait a moment.'); ok = false }
      return ok;
    };
    const generateLocalChallenge = () => {
      const min = 2;
      const max = 12;
      let left = Math.floor(Math.random() * (max - min + 1)) + min;
      let right = Math.floor(Math.random() * (max - min + 1)) + min;
      const op = Math.random() < 0.5 ? '+' : '-';
      if (op === '-' && right > left) {
        const tmp = left; left = right; right = tmp;
      }
      const answer = op === '+' ? (left + right) : (left - right);
      const now = Date.now();
      const payload = `${left}${op}${right}=${answer}_${now}`;
      const token = 'client_' + btoa(payload);
      return {
        prompt: `What is ${left} ${op} ${right}?`,
        token: token,
        answer: String(answer)
      };
    };
    const setCaptchaLoadingState = (isLoading) => {
      if (captchaRefresh) captchaRefresh.disabled = isLoading;
      if (captchaPrompt) captchaPrompt.textContent = isLoading ? 'Loading security question…' : captchaPrompt.textContent;
    };
    const loadCaptcha = async ({ silent = false } = {}) => {
      if (!captchaPrompt || !captchaTokenInput || !captchaAnswerInput) return true;

      setCaptchaLoadingState(true);
      showErr('captcha_answer', '');

      try {
        const response = await fetch('/php/contact-captcha.php', {
          method: 'GET',
          headers: { 'Accept': 'application/json' },
          cache: 'no-store'
        });
        const result = await response.json();
        const challenge = result?.captcha;

        if (!response.ok || result?.status !== 'success' || !challenge?.token || !challenge?.prompt) {
          throw new Error(result?.message || 'Unable to load the security check.');
        }

        captchaPrompt.textContent = challenge.prompt;
        captchaTokenInput.value = challenge.token;
        captchaAnswerInput.value = '';
        captchaAnswerInput.disabled = false;
        return true;
      } catch (error) {
        const fallback = generateLocalChallenge();
        captchaPrompt.textContent = fallback.prompt;
        captchaTokenInput.value = fallback.token;
        captchaAnswerInput.value = '';
        captchaAnswerInput.disabled = false;
        showErr('captcha_answer', '');
        return true;
      } finally {
        if (captchaRefresh) captchaRefresh.disabled = false;
      }
    };
    const params = new URLSearchParams(window.location.search);
    const fallbackStatus = params.get('form_status');
    const fallbackMessage = params.get('form_message');
    if (fallbackStatus && fallbackMessage) {
      setFormAlert(fallbackStatus === 'success' ? 'success' : 'error', fallbackMessage);
      const cleanUrl = `${window.location.pathname}${window.location.hash}`;
      window.history.replaceState({}, document.title, cleanUrl);
    }
    if (captchaRefresh) {
      captchaRefresh.addEventListener('click', () => {
        loadCaptcha();
      });
    }
    loadCaptcha({ silent: true });
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearFormAlert();
      if (!validate()) return;
      const btn = form.querySelector('[type="submit"]');
      const orig = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Sending…';
      btn.disabled = true;
      const pageUrlInput = form.querySelector('[name="page_url"]');
      if (pageUrlInput) pageUrlInput.value = window.location.href;
      const formData = new FormData(form);
      formData.set('page_url', window.location.href);

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          headers: { 'Accept': 'application/json' },
          body: formData
        });

        let result = null;
        try {
          result = await response.json();
        } catch (_) {}

        btn.innerHTML = orig;
        btn.disabled = false;

        if (response.ok) {
          const successMessage = "Thanks for your message! We'll get back to you within 24 hours.";
          form.reset();
          if (captchaTokenInput) captchaTokenInput.value = '';
          clearFormAlert();
          setFormAlert('success', successMessage);
          toast('success', successMessage);
          loadCaptcha({ silent: true });
          return;
        }

        if (Array.isArray(result?.errors)) {
          result.errors.forEach(({ field, message }) => {
            if (field && ['name', 'email', 'website', 'service', 'message', 'captcha_answer'].includes(field)) {
              showErr(field, message || 'Please review this field.');
            }
          });
        }

        if (result?.errors?.some(err => err.field === 'captcha_answer')) {
          loadCaptcha({ silent: true });
        }

        const errorMessage =
          result?.errors?.map(err => err.message).filter(Boolean).join(' ') ||
          result?.message ||
          'Something went wrong. Please email us at info.a1technovation@gmail.com';

        setFormAlert('error', errorMessage);
        toast('error', errorMessage);
      } catch (err) {
        btn.innerHTML = orig;
        btn.disabled = false;
        form.submit();
      }
    });
  }

  /* ── NEWSLETTER FORM ────────────────────────────────────────── */
  document.querySelectorAll('.newsletter-form').forEach(f => {
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const input = f.querySelector('input[type="email"]');
      const nameInput = f.querySelector('input[name="name"]');
      const status = f.querySelector('.newsletter-status');
      const btn = f.querySelector('[type="submit"]');
      const email = input?.value.trim() || '';
      if (!email) return;

      const setStatus = (type, message) => {
        if (!status) return;
        status.hidden = false;
        status.className = `newsletter-status ${type}`;
        status.textContent = message;
      };

      const original = btn?.innerHTML;
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
      }

      try {
        const endpoint = f.getAttribute('action') || '/api/newsletter_subscribe';
        const response = await fetch(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            email,
            name: nameInput?.value.trim() || '',
            source: f.dataset.source || window.location.pathname || 'website',
          }),
        });
        const result = await response.json().catch(() => ({}));
        const message = result.message || (response.ok ? 'Please check your email to confirm your subscription.' : 'Subscription failed. Please try again.');
        setStatus(response.ok ? 'success' : 'error', message);
        toast(response.ok ? 'success' : 'error', message);
        if (response.ok) f.reset();
      } catch (err) {
        const message = 'Subscription is temporarily unavailable. Please try again later.';
        setStatus('error', message);
        toast('error', message);
      } finally {
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = original;
        }
      }
    });
  });

  /* ── TOAST NOTIFICATION ─────────────────────────────────────── */
  window.toast = (type, message) => {
    const existing = document.querySelector('.toast');
    if (existing) existing.remove();
    const icons = { success: 'fa-check-circle', error: 'fa-times-circle', info: 'fa-info-circle' };
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.innerHTML = `<i class="fas ${icons[type] || icons.info} t-ico"></i><span>${message}</span>`;
    document.body.appendChild(el);
    requestAnimationFrame(() => { requestAnimationFrame(() => el.classList.add('show')) });
    setTimeout(() => { el.classList.remove('show'); setTimeout(() => el.remove(), 400) }, 4000);
  };

  /* ── SMOOTH ANCHOR SCROLL ───────────────────────────────────── */
  document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
      const target = document.querySelector(a.getAttribute('href'));
      if (target) { e.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }) }
    });
  });

  /* ── LAZY IMAGES ────────────────────────────────────────────── */
  if ('IntersectionObserver' in window) {
    document.querySelectorAll('img[data-src]').forEach(img => {
      const io = new IntersectionObserver(([e]) => {
        if (e.isIntersecting) { img.src = img.dataset.src; img.removeAttribute('data-src'); io.unobserve(img) }
      }, { rootMargin: '200px' });
      io.observe(img);
    });
  }

  /* ── ORDER WITH FIVERR & UPWORK 8:2 SMALL POPUP ────────────────── */
  function initOrderPromoPopup() {
    // Suppress on the order page itself
    if (window.location.pathname.includes('order-with-fiverr-and-upwork')) {
      return;
    }

    // Clean up legacy permanent dismissal flag if present from previous testing
    try {
      if (localStorage.getItem('a1_order_popup_dismissed')) {
        localStorage.removeItem('a1_order_popup_dismissed');
      }
    } catch (e) {}
    document.cookie = 'a1_order_popup_dismissed=; path=/; max-age=0; SameSite=Lax';

    // Cookie helpers for fallback
    function getCookie(name) {
      const match = document.cookie.match(new RegExp('(^|;\\s*)' + name + '=([^;]*)'));
      return match ? decodeURIComponent(match[2]) : null;
    }

    function setCookie(name, val, maxAgeSec) {
      document.cookie = name + '=' + encodeURIComponent(val) + '; path=/; max-age=' + maxAgeSec + '; SameSite=Lax';
    }

    function getSnoozeCount() {
      try {
        const val = localStorage.getItem('a1_order_popup_snooze');
        if (val !== null) {
          const parsed = parseInt(val, 10);
          if (!isNaN(parsed)) return parsed;
        }
      } catch (err) {}
      const cVal = getCookie('a1_order_popup_snooze');
      if (cVal !== null) {
        const parsed = parseInt(cVal, 10);
        if (!isNaN(parsed)) return parsed;
      }
      return 0;
    }

    function setSnoozeCount(count) {
      try {
        localStorage.setItem('a1_order_popup_snooze', String(count));
      } catch (err) {}
      setCookie('a1_order_popup_snooze', String(count), 31536000);
    }

    // Check snooze on page load: if > 0, decrement by 1 and suppress on this page
    const currentSnooze = getSnoozeCount();
    if (currentSnooze > 0) {
      setSnoozeCount(currentSnooze - 1);
      return;
    }

    setTimeout(() => {
      // Re-verify snooze in case another tab or action snoozed it
      if (getSnoozeCount() > 0) return;
      if (document.getElementById('orderPromoPopup')) return;

      const popup = document.createElement('aside');
      popup.id = 'orderPromoPopup';
      popup.className = 'order-promo-popup not-prose';
      popup.setAttribute('role', 'region');
      popup.setAttribute('aria-label', 'Order on Fiverr and Upwork');
      popup.innerHTML = `
        <div class="popup-icons-wrap" aria-hidden="true">
          <div class="badge-icon badge-upwork" title="Upwork"><i class="fa-brands fa-upwork"></i></div>
          <div class="badge-icon badge-fiverr" title="Fiverr"><i class="fas fa-bolt"></i></div>
        </div>
        <div class="popup-content">
          <p class="popup-title">Order on Fiverr &amp; Upwork</p>
          <p class="popup-sub"><i class="fas fa-shield-halved"></i> 100% Escrow • 18 Gigs</p>
        </div>
        <a href="/order-with-fiverr-and-upwork" class="popup-cta-btn" id="orderPopupCta">
          <span>View Gigs</span> <i class="fas fa-arrow-right"></i>
        </a>
        <button class="popup-close-btn" id="closeOrderPopup" aria-label="Cancel and close popup" title="Cancel and close" style="position:absolute;top:-9px;right:-9px;left:auto;width:26px;height:26px;border-radius:50%;background:#ef4444;border:2px solid #ffffff;color:#ffffff;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:10005;box-shadow:0 4px 14px rgba(0,0,0,0.45);padding:0;outline:none;">
          <svg viewBox="0 0 24 24" width="13" height="13" stroke="#ffffff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" fill="none" style="display:block;pointer-events:none;">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
      `;

      document.body.appendChild(popup);

      requestAnimationFrame(() => {
        requestAnimationFrame(() => {
          popup.classList.add('active');
        });
      });

      const dismissPopup = (e) => {
        if (e) {
          e.preventDefault();
          e.stopPropagation();
        }
        // Snooze for the next 3 pages
        setSnoozeCount(3);
        popup.classList.remove('active');
        setTimeout(() => {
          if (popup && popup.parentNode) {
            popup.parentNode.removeChild(popup);
          }
        }, 350);
      };

      const closeBtn = document.getElementById('closeOrderPopup');
      if (closeBtn) {
        closeBtn.addEventListener('click', dismissPopup);
        closeBtn.addEventListener('touchend', dismissPopup, { passive: false });
      }

      const ctaBtn = document.getElementById('orderPopupCta');
      if (ctaBtn) {
        ctaBtn.addEventListener('click', () => {
          setSnoozeCount(3);
        });
      }
    }, 2500);
  }

  initOrderPromoPopup();

});

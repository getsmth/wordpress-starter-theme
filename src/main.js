// WP Starter — front-end entry. Owns the base stylesheet + page behaviors,
// and auto-wires per-block styles/view scripts via import.meta.glob.
import './scss/main.scss';
import './scss/blocks.scss';
import './scss/styleguide.scss';
import './scss/media.scss';

/**
 * WP Starter — frontend enhancements.
 *
 * Block templates render valid HTML without JS; this file is progressive
 * enhancement only. Code paths are gated by feature detection — removing
 * a block has zero effect on the rest.
 */

// Respect the user's reduced-motion preference for JS-driven animation.
const PREFERS_REDUCED_MOTION =
  typeof window.matchMedia === 'function' &&
  window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Focus-trap helpers — for modals/dialogs that don't get native focus trapping.
function wpsFocusable(container) {
  return [
    ...container.querySelectorAll(
      'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])'
    ),
  ].filter((el) => el.offsetWidth || el.offsetHeight || el.getClientRects().length);
}
function wpsTrapTab(container, e) {
  if (e.key !== 'Tab') return;
  const f = wpsFocusable(container);
  if (!f.length) return;
  const first = f[0];
  const last = f[f.length - 1];
  if (e.shiftKey && document.activeElement === first) {
    e.preventDefault();
    last.focus();
  } else if (!e.shiftKey && document.activeElement === last) {
    e.preventDefault();
    first.focus();
  }
}

// Reveal failsafe: .reveal starts at opacity:0 and is revealed by the observer
// below. If that observer never runs — no IntersectionObserver, or an uncaught
// error in any module — force everything visible so content is never stuck hidden.
function wpsRevealAll() {
  document.querySelectorAll('.reveal').forEach((el) => el.classList.add('visible'));
}
window.addEventListener('error', wpsRevealAll);

// ── Nav scroll effect ────────────────────────────────────────────────────────
const nav = document.getElementById('site-nav');
if (nav) {
  const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 40);
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
}

// ── Mobile hamburger ────────────────────────────────────────────────────────
const hamburger = document.querySelector('.nav-hamburger');
const navLinks = document.querySelector('.nav-links');
if (hamburger && navLinks) {
  const closeNav = (returnFocus) => {
    hamburger.setAttribute('aria-expanded', 'false');
    navLinks.classList.remove('is-open');
    if (returnFocus) hamburger.focus();
  };
  hamburger.addEventListener('click', () => {
    const open = hamburger.getAttribute('aria-expanded') === 'true';
    hamburger.setAttribute('aria-expanded', String(!open));
    navLinks.classList.toggle('is-open', !open);
    if (!open) navLinks.querySelector('a')?.focus(); // move focus into the menu
  });
  // Close on link click, and on Escape (returning focus to the toggle).
  navLinks.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => closeNav(false)));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && navLinks.classList.contains('is-open')) closeNav(true);
  });
}

// ── Scroll-reveal ────────────────────────────────────────────────────────────
const revealEls = document.querySelectorAll('.reveal');
if (revealEls.length && 'IntersectionObserver' in window) {
  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          e.target.classList.add('visible');
          observer.unobserve(e.target);
        }
      });
    },
    { threshold: 0.1 }
  );
  revealEls.forEach((el) => observer.observe(el));
} else {
  // No IntersectionObserver (or nothing to reveal) → never leave content hidden.
  wpsRevealAll();
}

// ── Block behaviors ───────────────────────────────────────────────────────────
// Progressive enhancement for the theme's blocks. Idempotent + root-scoped: each
// element is guarded with a data flag so re-running never double-binds, and a
// `root` can be passed to scope the queries. That lets the Gutenberg editor
// re-init a single block's preview on every render (see the acf hook at the
// bottom) without touching the rest of the page.
function initBlocks(root = document) {
  // Accordion: single-open mode
  root.querySelectorAll('[data-accordion="single"]').forEach((group) => {
    if (group.dataset.wpsAccordionReady) return;
    group.dataset.wpsAccordionReady = '1';
    group.querySelectorAll('details').forEach((d) => {
      d.addEventListener('toggle', () => {
        if (!d.open) return;
        group.querySelectorAll('details').forEach((other) => {
          if (other !== d) other.open = false;
        });
      });
    });
  });

  // Stats counters: animate number on first viewport entry
  const counters = root.querySelectorAll('.stats__number[data-count-to]');
  if (counters.length && 'IntersectionObserver' in window) {
    const animate = (el, target, duration = 1400) => {
      if (PREFERS_REDUCED_MOTION) {
        el.textContent = String(target);
        return;
      }
      const start = performance.now();
      const tick = (now) => {
        const p = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(target * eased).toLocaleString();
        if (p < 1) requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    };
    const counterObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach((e) => {
          if (!e.isIntersecting) return;
          const target = Number(e.target.dataset.countTo);
          if (Number.isFinite(target)) animate(e.target, target);
          counterObserver.unobserve(e.target);
        });
      },
      { threshold: 0.4 }
    );
    counters.forEach((el) => {
      if (el.dataset.wpsCounterReady) return;
      el.dataset.wpsCounterReady = '1';
      counterObserver.observe(el);
    });
  }

  // Before/After comparison sliders
  root.querySelectorAll('[data-before-after]').forEach((fig) => {
    const range = fig.querySelector('.before-after__handle');
    if (!range || fig.dataset.wpsBaReady) return;
    fig.dataset.wpsBaReady = '1';
    const setPos = (pct) => fig.style.setProperty('--ba-pos', `${pct}%`);

    range.addEventListener('input', (e) => setPos(e.target.value));
    range.addEventListener('change', (e) => setPos(e.target.value));

    // Click-anywhere on the figure jumps the handle there.
    fig.addEventListener('pointerdown', (e) => {
      if (e.target === range) return;
      const rect = fig.getBoundingClientRect();
      const pct = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
      range.value = String(Math.round(pct));
      setPos(pct);
    });
  });

  // Marquee: pause on hover (motion-respecting, CSS handles the animation)
  root.querySelectorAll('.marquee').forEach((m) => {
    if (m.dataset.wpsMarqueeReady) return;
    m.dataset.wpsMarqueeReady = '1';
    m.addEventListener('mouseenter', () => m.style.setProperty('--marquee-play-state', 'paused'));
    m.addEventListener('mouseleave', () => m.style.removeProperty('--marquee-play-state'));
  });

  // Sliders use Swiper — bundled (not CDN) + code-split. Load it only when a
  // [data-wps-swiper] element is in this root, so Swiper's weight stays off every
  // page without one (Media demo + the acf/slider block share this).
  if (root.querySelector('[data-wps-swiper]')) {
    import('./js/slider.js').then((m) => m.initSwipers(root));
  }
}

initBlocks();

// ── Contact modal: open from any [data-modal="contact"] trigger ──────────────
const modal = document.getElementById('contact-modal');
document.querySelectorAll('[data-modal="contact"]').forEach((trigger) => {
  trigger.addEventListener('click', (e) => {
    if (!modal) return;
    e.preventDefault();
    modal.showModal?.() ?? modal.setAttribute('open', '');
    document.body.style.overflow = 'hidden';
  });
});
if (modal) {
  const closeModal = () => {
    if (typeof modal.close === 'function') modal.close();
    else modal.removeAttribute('open'); // non-<dialog> fallback opened via setAttribute
    document.body.style.overflow = '';
  };
  modal.addEventListener('close', () => {
    document.body.style.overflow = '';
  });
  modal.querySelector('[data-modal-close]')?.addEventListener('click', closeModal);
  // Native <dialog> traps focus + handles Escape itself; for the non-dialog
  // fallback provide an Escape hatch (so the trap below is never a keyboard trap)
  // and keep focus inside while open.
  if (typeof modal.showModal !== 'function') {
    modal.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeModal();
      else wpsTrapTab(modal, e);
    });
  }
}

// ── Contact form (AJAX) ──────────────────────────────────────────────────────
const form = document.getElementById('contact-form');
if (form && window.wpStarter) {
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('[type=submit]');
    btn.disabled = true;
    const msg = form.querySelector('.form-message');
    if (msg) msg.className = 'form-message';

    const data = new FormData(form);
    data.append('action', 'wps_contact');
    data.append('nonce', window.wpStarter.nonce);

    try {
      const res = await fetch(window.wpStarter.ajaxUrl, { method: 'POST', body: data });
      const json = await res.json();
      if (msg) {
        msg.textContent = json.data?.message ?? '';
        msg.className = 'form-message ' + (json.success ? 'success' : 'error');
      }
      if (json.success) form.reset();
    } catch {
      if (msg) {
        msg.textContent = 'Network error — please try again.';
        msg.className = 'form-message error';
      }
    } finally {
      btn.disabled = false;
    }
  });
}

// Per-block component styles + front-end behavior — drop-a-folder-and-go.
// A new blocks/<slug>/style.scss or view.js is picked up with zero edits here.
import.meta.glob('../blocks/*/style.scss', { eager: true });
import.meta.glob('../blocks/*/view.js', { eager: true });

// ── Gutenberg editor preview parity ──────────────────────────────────────────
// ACF renders block previews server-side and injects them into the editor, then
// re-renders on every field change. Re-run the block behaviors on each render so
// previews animate/interact like the front end. This bundle is loaded in the
// editor by inc/enqueue.php (enqueue_block_editor_assets); on the front end there
// is no window.acf, so this is a no-op. $el is the rendered preview element, so
// initBlocks scopes to just that block.
if (window.acf && typeof window.acf.addAction === 'function') {
  window.acf.addAction('render_block_preview', ($el) => {
    const el = $el && $el[0] ? $el[0] : $el;
    if (el && el.nodeType === 1) initBlocks(el);
  });
}

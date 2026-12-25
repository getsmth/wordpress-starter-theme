// Shared Swiper initialiser — the ONE slider technology in the theme.
//
// Bundled (not CDN) and code-split: main.js dynamically import()s this module
// only when a [data-wps-swiper] element is on the page, so Swiper's weight stays
// off every other page. Used by the Media demo and the acf/slider block.
//
// Markup contract:
//   <div data-wps-swiper [data-effect="creative"] [data-loop="true"]
//        [data-per-view="1"] [data-gap="24"] [data-autoplay="5000"]>
//     <div class="swiper">
//       <div class="swiper-wrapper">
//         <div class="swiper-slide">…</div>
//       </div>
//     </div>
//     <button class="swiper-prev">‹</button>
//     <div class="swiper-pagination"></div>
//     <button class="swiper-next">›</button>
//   </div>

import Swiper from 'swiper';
import { Navigation, Pagination, A11y, Keyboard, Autoplay, EffectCreative } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/navigation';
import 'swiper/css/pagination';
import 'swiper/css/effect-creative';

export function initSwipers(root = document) {
  root.querySelectorAll('[data-wps-swiper]').forEach((el) => {
    if (el.dataset.swiperReady) return;
    const container = el.querySelector('.swiper');
    if (!container) return;

    const modules = [Navigation, Pagination, A11y, Keyboard];
    const opts = {
      slidesPerView: parseFloat(el.dataset.perView) || 1,
      spaceBetween: parseInt(el.dataset.gap, 10) || 24,
      loop: el.dataset.loop === 'true',
      grabCursor: true,
      keyboard: { enabled: true },
      a11y: { enabled: true },
    };

    const next = el.querySelector('.swiper-next');
    const prev = el.querySelector('.swiper-prev');
    if (next && prev) {
      opts.navigation = { nextEl: next, prevEl: prev };
    }
    const pagination = el.querySelector('.swiper-pagination');
    if (pagination) {
      opts.pagination = { el: pagination, clickable: true };
    }
    if (el.dataset.autoplay) {
      modules.push(Autoplay);
      opts.autoplay = { delay: parseInt(el.dataset.autoplay, 10) || 5000, pauseOnMouseEnter: true };
    }
    if (el.dataset.effect === 'creative') {
      modules.push(EffectCreative);
      opts.effect = 'creative';
      opts.creativeEffect = {
        prev: { translate: ['-20%', 0, -1] },
        next: { translate: ['100%', 0, 0] },
      };
    }

    opts.modules = modules;
    el.swiperInstance = new Swiper(container, opts);
    el.dataset.swiperReady = '1';
  });
}

// Fullscreen Swiper lightbox — used by the acf/gallery block (blocks/gallery/view.js).
// items: [{ full, alt }]. Builds an overlay, traps Esc/backdrop-click to close.
export function openLightbox(items, startIndex = 0) {
  if (!Array.isArray(items) || !items.length) return;

  const esc = (s) =>
    String(s || '').replace(
      /[&<>"]/g,
      (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]
    );

  const overlay = document.createElement('div');
  overlay.className = 'wps-lightbox';
  overlay.setAttribute('role', 'dialog');
  overlay.setAttribute('aria-modal', 'true');
  overlay.innerHTML =
    '<button class="wps-lightbox__close" aria-label="Close" type="button">×</button>' +
    '<div class="swiper"><div class="swiper-wrapper">' +
    items
      .map(
        (it) =>
          `<div class="swiper-slide"><img src="${encodeURI(it.full)}" alt="${esc(it.alt)}"></div>`
      )
      .join('') +
    '</div><div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div>';

  document.body.appendChild(overlay);
  document.body.style.overflow = 'hidden';

  const swiper = new Swiper(overlay.querySelector('.swiper'), {
    modules: [Navigation, Keyboard, A11y],
    initialSlide: startIndex,
    loop: items.length > 1,
    navigation: {
      nextEl: overlay.querySelector('.swiper-button-next'),
      prevEl: overlay.querySelector('.swiper-button-prev'),
    },
    keyboard: { enabled: true },
    a11y: { enabled: true },
  });

  const onKey = (e) => {
    if (e.key === 'Escape') close();
  };
  function close() {
    document.removeEventListener('keydown', onKey);
    document.body.style.overflow = '';
    swiper.destroy(true, true);
    overlay.classList.remove('is-open');
    overlay.addEventListener('transitionend', () => overlay.remove(), { once: true });
  }
  overlay.querySelector('.wps-lightbox__close').addEventListener('click', close);
  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) close();
  });
  document.addEventListener('keydown', onKey);

  requestAnimationFrame(() => overlay.classList.add('is-open'));
}

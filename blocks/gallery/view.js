// Gallery lightbox — opens images in a fullscreen Swiper overlay.
//
// The Swiper code lives in the shared, code-split src/js/slider.js chunk, so the
// library only downloads when a visitor actually opens the lightbox (this file
// itself is tiny and lives in the main bundle via the import.meta.glob in main.js).
document.querySelectorAll('.block-gallery__grid[data-lightbox="1"]').forEach((grid) => {
  const links = [...grid.querySelectorAll('.block-gallery__link')];
  if (!links.length) return;

  const items = links.map((a) => ({ full: a.dataset.full, alt: a.dataset.alt || '' }));

  links.forEach((link, i) => {
    link.addEventListener('click', async (e) => {
      e.preventDefault();
      const { openLightbox } = await import('../../src/js/slider.js');
      openLightbox(items, i);
    });
  });
});

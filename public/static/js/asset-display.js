// Independent of the countdown, audio and easter eggs.
// Valid images are visible in the server HTML, even with JavaScript disabled.
// Relancé après un changement de page sans rechargement (window.bikiniAssetDisplay).
(() => {
  const setup = () => document.querySelectorAll('img[data-fallback]').forEach((image) => {
    const fallback = document.getElementById(image.dataset.fallback);
    const container = image.dataset.container
      ? document.getElementById(image.dataset.container) : null;
    const show = (loaded) => {
      image.hidden = !loaded;
      if (fallback) fallback.hidden = loaded;
      if (container) container.classList.toggle('has-character-image', loaded);
    };
    image.addEventListener('load', () => show(image.naturalWidth > 0));
    image.addEventListener('error', () => show(false));
    if (image.complete) show(image.naturalWidth > 0);
  });
  setup();
  if (typeof window !== 'undefined') window.bikiniAssetDisplay = setup;
})();

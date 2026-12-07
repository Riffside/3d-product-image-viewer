(() => {
  const panel = document.querySelector('.yh-product-model');
  if (!panel) return;
  const presets = {
    front: ['25deg 70deg 105%', 'auto auto auto', 'auto'],
    rear: ['175deg 75deg 105%', 'auto auto auto', 'auto']
  };
  const display = panel.querySelector('.yh-model-display');
  const poster = display.querySelector('img');
  const play = display.querySelector('button');
  const controls = panel.querySelector('.yh-model-controls');
  const status = panel.querySelector('[role=status]');
  let posterObserver;
  function revealPoster() {
    posterObserver?.disconnect();
    if (!poster?.dataset.yhPoster) return;
    poster.src = poster.dataset.yhPoster;
    delete poster.dataset.yhPoster;
    poster.hidden = false;
  }
  if (poster && 'IntersectionObserver' in window) {
    posterObserver = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) revealPoster();
    });
    posterObserver.observe(display);
  } else {
    revealPoster();
  }
  let guide = null;
  let viewer, pending = false;
  function preset(key) {
    const [orbit,target,field] = presets[key];
    viewer.cameraOrbit=orbit; viewer.cameraTarget=target; viewer.fieldOfView=field;
  }
  function fail() {
    guide?.destroy();
    guide = null;
    viewer?.remove();
    viewer = null;
    pending = false;
    if (poster) poster.hidden = false;
    if (controls) controls.hidden = true;
    play.hidden = false;
    play.disabled = false;
    play.textContent = 'تلاش دوباره';
    status.hidden = false;
    status.textContent = 'مدل بارگذاری نشد.';
  }
  async function activate() {
    if (pending || viewer) return;
    pending = true;
    revealPoster();
    play.disabled = true;
    play.textContent = 'در حال بارگذاری…';
    status.hidden = true;
    try {
      const options = panel.querySelector('.yh-guide');
      await Promise.all([
        import(panel.dataset.library),
        options ? import(options.dataset.module) : null
      ]);
      await customElements.whenDefined('model-viewer');
      viewer = document.createElement('model-viewer');
      const attributes = {
        alt:panel.dataset.name, 'camera-controls':'', 'interaction-prompt':'none', 'touch-action':'pan-y',
        'disable-zoom':'', 'disable-pan':'', 'disable-tap':'',
        'min-camera-orbit':'auto 0deg 4%', 'max-camera-orbit':'auto 180deg 250%',
        'min-field-of-view':'12deg', 'max-field-of-view':'54deg', 'tone-mapping':'neutral',
        'environment-image':'neutral', 'shadow-intensity':'.58', loading:'lazy'
      };
      for (const [k,v] of Object.entries(attributes)) viewer.setAttribute(k,v);
      preset('front');
      viewer.addEventListener('load',() => {
        pending = false;
        if (poster) poster.hidden = true;
        const hadFocus = document.activeElement === play;
        play.hidden = true;
        if (controls) controls.hidden = false;
        if (options) guide = window.yhMicroscopeGuide(panel, viewer, () => preset('front'));
        if (hadFocus) viewer.focus({preventScroll:true});
      },{once:true});
      viewer.addEventListener('error',fail,{once:true});
      display.prepend(viewer);
      viewer.src = panel.dataset.src;
    } catch { fail(); }
  }
  play.addEventListener('click',activate);
  poster?.addEventListener('click',activate);
  const tabs = document.querySelectorAll('a[href="#tab-product_3d"]');
  // Some themes click their default tab during setup. Only a visitor or a deep link should start the download.
  tabs.forEach(tab => tab.addEventListener('click', event => {
    if (event.isTrusted || location.hash === '#tab-product_3d') activate();
  }));
  window.addEventListener('hashchange', () => {
    if (location.hash === '#tab-product_3d') activate();
  });
  if (location.hash === '#tab-product_3d') {
    const nativeTab = Array.from(tabs).find(tab => tab.getAttribute('role') === 'tab');
    if (nativeTab) {
      if (document.readyState === 'complete') nativeTab.click();
      else window.addEventListener('load', () => nativeTab.click(), { once: true });
    }
    activate();
  }
  controls?.addEventListener('click',event => {
    const button = event.target.closest('button');
    if (!button || !viewer) return;
    if (button.dataset.view) {
      guide?.clear();
      preset(button.dataset.view);
    }
  });
})();

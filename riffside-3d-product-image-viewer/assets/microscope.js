window.yhMicroscopeGuide = function (panel, viewer, overview) {
  const side = panel.querySelector('.yh-guide');
  const options = side.querySelector('.yh-guide-options');
  const info = side.querySelector('.yh-guide-info');
  const reset = side.querySelector('.yh-guide-reset');
  const help = side.querySelector('.yh-guide-help');
  const parts = JSON.parse(side.dataset.parts);
  // Projected screen coordinates use a physical left-hand origin in model-viewer.
  viewer.dir = 'ltr';
  viewer.setAttribute('disable-tap', '');
  const buttons = new Map();
  const meters = point => point.map(value => value + 'm').join(' ');
  let selected = null;

  function highlight(part) {
    selected = part;
    panel.classList.toggle('yh-guide-detail', Boolean(part));
    for (const [id, pair] of buttons) {
      pair.forEach(button => button.setAttribute('aria-pressed', String(id === part?.id)));
    }
    info.querySelector('h4').textContent = part?.title || '';
    info.querySelector('p').textContent = part?.text || '';
    info.hidden = !part;
    reset.hidden = !part;
    help.hidden = Boolean(part);
    if (part && options.scrollWidth > options.clientWidth) {
      // Reveal the active part on the horizontal strip without scrolling the page.
      const item = buttons.get(part.id)[0].getBoundingClientRect();
      const rail = options.getBoundingClientRect();
      if (item.left < rail.left + 6) options.scrollBy(item.left - rail.left - 6, 0);
      else if (item.right > rail.right - 6) options.scrollBy(item.right - rail.right + 6, 0);
    }
  }
  function focus(part) {
    highlight(part);
    const [azimuth, elevation, radius] = part.orbit;
    viewer.cameraTarget = meters(part.target || part.position);
    viewer.cameraOrbit = azimuth + 'deg ' + elevation + 'deg ' + radius + 'm';
    viewer.fieldOfView = (part.fov || 30) + 'deg';
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) viewer.jumpCameraToGoal();
  }
  function restore() {
    const previous = selected;
    highlight(null);
    overview();
    if (previous) buttons.get(previous.id)[0].focus({ preventScroll: true });
  }
  reset.addEventListener('click', restore);
  parts.forEach((part, index) => {
    const tag = document.createElement('button');
    tag.type = 'button';
    tag.className = 'yh-guide-dot';
    tag.slot = 'hotspot-' + part.id;
    tag.dataset.position = meters(part.position);
    tag.dataset.normal = part.normal.join(' ');
    tag.dataset.visibilityAttribute = 'visible';
    tag.tabIndex = -1; // The adjacent list provides the same controls to keyboard users.
    tag.setAttribute('aria-label', part.title);
    tag.title = part.title;
    tag.textContent = (index + 1).toLocaleString('fa-IR');
    const option = document.createElement('button');
    option.type = 'button';
    option.textContent = part.title;
    option.dataset.part = part.id;
    for (const control of [option, tag]) {
      control.addEventListener('click', event => { event.stopPropagation(); focus(part); });
    }
    buttons.set(part.id, [option, tag]);
    viewer.append(tag);
    options.append(option);
  });

  // Raycast the actual surface so an ordinary click on the part also opens its card.
  // Track the whole gesture to distinguish rotation and two-finger zoom from a tap.
  let down = null;
  const pointers = new Set();
  viewer.addEventListener('pointerdown', event => {
    pointers.add(event.pointerId);
    down = pointers.size === 1 && event.button === 0 ? [event.clientX, event.clientY] : null;
  }, true);
  viewer.addEventListener('pointermove', event => {
    if (down && Math.hypot(event.clientX - down[0], event.clientY - down[1]) > 7) down = null;
  }, true);
  viewer.addEventListener('pointercancel', event => { pointers.delete(event.pointerId); down = null; }, true);
  viewer.addEventListener('pointerup', event => {
    pointers.delete(event.pointerId);
    const tap = down;
    down = null;
    if (!tap || pointers.size || event.composedPath().some(node => node?.classList?.contains('yh-guide-dot'))) return;
    const hit = viewer.positionAndNormalFromPoint(event.clientX, event.clientY);
    if (!hit) return;
    let nearest = null, best = 1;
    for (const part of parts) {
      const [x, y, z] = part.position;
      const cosine = hit.normal.x * part.normal[0] + hit.normal.y * part.normal[1] + hit.normal.z * part.normal[2];
      if (cosine < -0.25) continue;
      const score = Math.hypot(hit.position.x - x, hit.position.y - y, hit.position.z - z) / part.radius;
      if (score <= best) { nearest = part; best = score; }
    }
    if (nearest) focus(nearest);
  }, true);
  highlight(null);
  side.hidden = false;
  panel.classList.add('yh-guide-active');
  return {
    clear: () => highlight(null),
    destroy() {
      reset.removeEventListener('click', restore);
      options.replaceChildren();
      side.hidden = true;
      panel.classList.remove('yh-guide-active', 'yh-guide-detail');
    }
  };
};

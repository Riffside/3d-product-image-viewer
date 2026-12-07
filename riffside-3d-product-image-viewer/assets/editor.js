(() => {
  const box = document.getElementById('yh-product-model-file');
  if (!box) return;
  const input = box.querySelector('[name="yh_model_attachment"]');
  const filename = box.querySelector('.yh-model-filename');
  const clear = box.querySelector('.yh-model-clear');
  const guide = box.querySelector('.yh-guide-editor');
  const manager = box.matches('form.yh-manager-card');
  const saveHint = manager ? 'دکمهٔ «ذخیرهٔ تغییرات مدل» را بزنید.' : 'محصول را به‌روزرسانی کنید.';
  const $ = selector => guide.querySelector(selector);
  const file = $('.yh-guide-file');
  const output = $('[name=yh_guide_json]');
  const summary = $('.yh-guide-summary');
  const dialog = $('.yh-mark-dialog');
  const canvas = $('.yh-mark-canvas');
  const list = $('.yh-mark-list');
  const title = $('.yh-part-title');
  const description = $('.yh-part-text');
  const visible = $('.yh-part-visible');
  const status = $('.yh-mark-status');
  const openButton = $('.yh-mark-open');
  const pickButton = $('.yh-mark-pick');
  const saveButton = $('.yh-mark-save');
  const removeButton = $('.yh-mark-delete');
  let media, viewer, current, draft, picking, ready;
  let modelUrl = guide.dataset.src;
  const vector = v => [v.x, v.y, v.z];
  const meters = values => values.map(v => v + 'm').join(' ');

  function count() {
    const n = current?.parts.length || 0;
    summary.textContent = input.value ? (n ? n.toLocaleString('fa-IR') + ' نقطه برای این مدل' : 'اولین نقطه را روی مدل انتخاب کنید.') : 'ابتدا فایل مدل سه‌بعدی را انتخاب کنید.';
  }
  function changed() {
    output.value = JSON.stringify({ ...current, manualModel: Number(input.value) });
    count();
  }
  if (manager) {
    const warn = event => {
      if (input.value !== (guide.dataset.savedModel === '0' ? '' : guide.dataset.savedModel) || output.value) {
        event.preventDefault();
        event.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', warn);
    box.addEventListener('submit', () => window.removeEventListener('beforeunload', warn));
  }
  function modelChanged() {
    if (dialog.open) dialog.close();
    viewer?.remove();
    viewer = null;
    ready = false;
    output.value = '';
    file.value = '';
    openButton.disabled = file.disabled = !input.value;
    const saved = input.value === guide.dataset.savedModel ? JSON.parse(guide.dataset.guide) : null;
    current = saved || { type: 'product', version: 1, parts: [] };
    count();
  }
  function setModel(id, name, url) {
    if (String(id) === input.value) return;
    modelUrl = url;
    input.value = id;
    filename.textContent = name;
    clear.hidden = !id;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }
  box.querySelector('.yh-model-select').addEventListener('click', () => {
    if (!media) {
      media = wp.media({ title: 'انتخاب مدل سه‌بعدی محصول', button: { text: 'استفاده از این مدل' },
        library: { type: 'model/gltf-binary' }, multiple: false });
      media.on('select', () => {
        const attachment = media.state().get('selection').first().toJSON();
        if (attachment.mime === 'model/gltf-binary') setModel(attachment.id, attachment.filename, attachment.url);
      });
    }
    media.open();
  });
  clear.addEventListener('click', () => setModel('', '', ''));
  input.addEventListener('change', modelChanged);

  function mark(part, pending = false) {
    const tag = document.createElement('button');
    tag.type = 'button';
    tag.className = 'yh-editor-pin';
    tag.slot = 'hotspot-' + part.id;
    tag.dataset.position = meters(part.position);
    tag.dataset.normal = part.normal.join(' ');
    tag.dataset.visibilityAttribute = 'visible';
    tag.dataset.selected = String(pending || part.id === list.value);
    tag.title = part.title || 'نقطهٔ انتخاب‌شده';
    tag.setAttribute('aria-label', tag.title);
    tag.textContent = pending ? '●' : (current.parts.indexOf(part) + 1).toLocaleString('fa-IR');
    tag.addEventListener('click', event => {
      event.stopPropagation();
      if (!pending && !picking) select(part.id);
    });
    viewer.append(tag);
  }
  function pins() {
    if (!ready) return;
    viewer.querySelectorAll('.yh-editor-pin').forEach(tag => tag.remove());
    current.parts.forEach(part => {
      if (part.id !== draft?.id || !draft?.position) mark(part);
    });
    if (draft?.position) mark(draft, true);
  }
  function setPicking(value) {
    picking = value;
    canvas.classList.toggle('is-picking', value);
    pickButton.setAttribute('aria-pressed', String(value));
  }
  function select(id) {
    const part = current.parts.find(item => item.id === id);
    list.value = part?.id || '';
    draft = part ? { ...part } : { id: '', visible: true };
    title.value = part?.title || '';
    description.value = part?.text || '';
    visible.checked = part?.visible !== false;
    removeButton.hidden = !part;
    setPicking(!part);
    saveButton.disabled = !ready || !part;
    status.textContent = part ? 'متن یا کادر را ویرایش کنید و نقطه را ثبت کنید.' : 'برای نقطهٔ جدید روی سطح قطعه بزنید.';
    if (part && ready) {
      const [az, el, distance] = part.orbit;
      viewer.cameraTarget = meters(part.target || part.position);
      viewer.cameraOrbit = az + 'deg ' + el + 'deg ' + distance + 'm';
      viewer.fieldOfView = (part.fov || 30) + 'deg';
      viewer.jumpCameraToGoal();
    } else if (ready) {
      viewer.cameraTarget = 'auto auto auto';
      viewer.cameraOrbit = '25deg 70deg 105%';
      viewer.fieldOfView = '32deg';
      viewer.jumpCameraToGoal();
    }
    pins();
  }
  function refresh(id = '') {
    list.replaceChildren(new Option('افزودن نقطهٔ جدید', ''));
    current.parts.forEach(part => list.add(new Option(part.title, part.id)));
    select(id);
  }
  list.addEventListener('change', () => select(list.value));
  pickButton.addEventListener('click', () => {
    setPicking(true);
    status.textContent = 'یک بار روی محل موردنظر بزنید. برای دیدن سمت دیگر، مدل را بکشید.';
  });
  function installPicking(v) {
    let start = null;
    const fingers = new Set();
    v.addEventListener('pointerdown', e => {
      fingers.add(e.pointerId);
      start = picking && e.button === 0 && fingers.size === 1 ? [e.clientX, e.clientY] : null;
    }, true);
    v.addEventListener('pointermove', e => {
      if (start && Math.hypot(e.clientX - start[0], e.clientY - start[1]) > 6) start = null;
    }, true);
    v.addEventListener('pointercancel', e => { fingers.delete(e.pointerId); start = null; }, true);
    v.addEventListener('pointerup', e => {
      fingers.delete(e.pointerId);
      if (!start || !ready || !picking || fingers.size) return;
      start = null;
      const hit = v.positionAndNormalFromPoint(e.clientX, e.clientY);
      if (!hit) { status.textContent = 'روی خود قطعه بزنید تا نقطه روی سطح مدل ثبت شود.'; return; }
      const orbit = v.getCameraOrbit();
      draft.position = vector(hit.position);
      draft.normal = vector(hit.normal);
      const size = v.getDimensions();
      const span = Math.max(size.x, size.y, size.z);
      draft.radius = Math.max(span * 0.035, 0.00001);
      v.cameraTarget = meters(draft.position);
      v.cameraOrbit = (orbit.theta * 180 / Math.PI) + 'deg ' + (orbit.phi * 180 / Math.PI) + 'deg ' + (span * 0.85) + 'm';
      v.fieldOfView = '30deg';
      v.jumpCameraToGoal();
      setPicking(false);
      saveButton.disabled = false;
      pins();
      status.textContent = 'محل انتخاب شد. عنوان و توضیح را وارد کنید و کادر دلخواه را ثبت کنید.';
    }, true);
  }
  async function open() {
    const id = input.value;
    if (!id) return;
    dialog.showModal();
    refresh();
    if (ready) return;
    pickButton.disabled = saveButton.disabled = true;
    status.textContent = 'در حال باز کردن مدل…';
    try {
      await import(guide.dataset.library);
      if (!dialog.open || id !== input.value || viewer) return;
      const v = document.createElement('model-viewer');
      viewer = v;
      v.dir = 'ltr'; // rtl-ignore R007: model-viewer projects pins from a physical left origin.
      for (const [name,value] of Object.entries({ 'camera-controls': '', 'disable-tap': '', 'interaction-prompt':'none',
        'alt':'مدل سه‌بعدی برای انتخاب نقطه', 'min-camera-orbit':'auto 0deg 4%', 'max-camera-orbit':'auto 180deg 250%',
        'min-field-of-view':'12deg','max-field-of-view':'54deg','environment-image':'neutral','tone-mapping':'neutral','loading':'eager' })) v.setAttribute(name,value);
      installPicking(v);
      v.addEventListener('load', () => {
        if (v !== viewer) return;
        ready = true;
        pickButton.disabled = false;
        select(list.value);
      }, { once:true });
      v.addEventListener('error', () => {
        if (v !== viewer) return;
        v.remove(); viewer = null; ready = false;
        status.textContent = 'مدل باز نشد. پنجره را ببندید و دوباره امتحان کنید.';
      }, { once:true });
      canvas.replaceChildren(v);
      v.src = modelUrl;
    } catch { status.textContent = 'نمایشگر باز نشد. پنجره را ببندید و دوباره امتحان کنید.'; }
  }
  openButton.addEventListener('click', open);
  dialog.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target === title) { event.preventDefault(); description.focus(); }
  });
  $('.yh-mark-close').addEventListener('click', () => dialog.close());
  saveButton.addEventListener('click', () => {
    if (!ready || !draft.position) return;
    if (!title.value.trim() || !description.value.trim()) {
      status.textContent = 'عنوان و توضیح نقطه را کامل کنید.';
      (!title.value.trim() ? title : description).focus(); return;
    }
    const orbit = viewer.getCameraOrbit();
    const deg = 180 / Math.PI;
    const part = { ...draft, id: draft.id || ('point-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2,7)),
      title:title.value.trim(), text:description.value.trim(), visible:visible.checked,
      orbit:[orbit.theta * deg, orbit.phi * deg, orbit.radius], target:vector(viewer.getCameraTarget()),
      fov:Math.min(54, Math.max(12, viewer.getFieldOfView())) };
    const index = current.parts.findIndex(p => p.id === part.id);
    if (index < 0) current.parts.push(part);
    else current.parts[index] = part;
    changed(); refresh(part.id);
    status.textContent = 'نقطه ثبت شد. برای ذخیره در فروشگاه، ' + saveHint;
  });
  removeButton.addEventListener('click', () => {
    current.parts = current.parts.filter(part => part.id !== list.value);
    changed(); refresh();
    status.textContent = 'نقطه حذف شد. برای ذخیرهٔ تغییر، ' + saveHint;
  });
  file.addEventListener('change', async () => {
    const chosen = file.files[0];
    if (!chosen || !input.value) return;
    try {
      const data = JSON.parse((await chosen.text()).replace(/^\uFEFF/, ''));
      if (file.files[0] !== chosen) return;
      if (!['microscope','product'].includes(data.type) || data.version !== 1 || !/^[0-9a-f]{64}$/.test(data.modelSha256) ||
          !Array.isArray(data.parts) || !data.parts.length || !data.parts.every(p => p && typeof p.title === 'string' &&
            typeof p.text === 'string' && [p.position,p.normal,p.orbit].every(v=>Array.isArray(v) && v.length===3 && v.every(Number.isFinite)))) throw new Error();
      current = data; changed();
    } catch { summary.textContent = 'فایل راهنمای معتبر همین مدل را انتخاب کنید.'; }
  });
  modelChanged();
})();

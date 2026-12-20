(function () {
  const type = document.getElementById('std-module-type');
  const fields = document.getElementById('std-educational-fields');
  if (!type || !fields) return;

  const update = () => {
    const support = type.value === 'support';
    fields.hidden = support;
    fields.disabled = support;
  };
  type.addEventListener('change', update);
  update();
})();

(function () {
  const source = document.getElementById('std-video-source');
  const youtube = document.getElementById('std-youtube-fields');
  const media = document.getElementById('std-media-fields');
  const attachment = document.getElementById('std-video-attachment');
  const filename = document.getElementById('std-video-filename');
  const select = document.getElementById('std-select-video');
  const remove = document.getElementById('std-remove-video');
  if (!source || !youtube || !media || !attachment || !filename || !select || !remove) return;

  const update = () => {
    youtube.hidden = source.value !== 'youtube';
    media.hidden = source.value !== 'media';
  };
  source.addEventListener('change', update);
  update();

  select.addEventListener('click', () => {
    const picker = wp.media({
      title: 'Odaberi video',
      button: { text: 'Odaberi video' },
      library: { type: 'video' },
      multiple: false,
    });
    picker.on('select', () => {
      const item = picker.state().get('selection').first().toJSON();
      attachment.value = String(item.id);
      filename.textContent = item.filename || item.title;
    });
    picker.open();
  });
  remove.addEventListener('click', () => {
    attachment.value = '';
    filename.textContent = 'Video nije odabran.';
  });
})();

(function () {
  const attachment = document.getElementById('std-pdf-attachment');
  const filename = document.getElementById('std-pdf-filename');
  const select = document.getElementById('std-select-pdf');
  const remove = document.getElementById('std-remove-pdf');
  if (!attachment || !filename || !select || !remove) return;

  select.addEventListener('click', () => {
    const picker = wp.media({
      title: 'Odaberi PDF',
      button: { text: 'Odaberi PDF' },
      library: { type: 'application/pdf' },
      multiple: false,
    });
    picker.on('select', () => {
      const item = picker.state().get('selection').first().toJSON();
      attachment.value = String(item.id);
      filename.textContent = item.filename || item.title;
    });
    picker.open();
  });
  remove.addEventListener('click', () => {
    attachment.value = '';
    filename.textContent = 'PDF nije odabran.';
  });
})();

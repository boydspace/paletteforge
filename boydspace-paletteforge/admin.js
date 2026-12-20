(() => {
  'use strict';
  const form = document.getElementById('ysm-form');
  if (!form) return;
  const name = form.querySelector('[name="style[name]"]');
  const id = form.querySelector('[name="style[id]"]');
  const slug = str => str.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0,48);
  let customId = id.readOnly || Boolean(id.value);
  if (!customId && name.value) id.value = slug(name.value);
  name.addEventListener('input', () => { if (!customId) id.value = slug(name.value); });
  id.addEventListener('input', () => { customId = Boolean(id.value); });
  const value = key => form.querySelector(`[name="style[${key}]"]`).value;
  const color = key => /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(value(key)) ? value(key) : '';
  const preview = document.getElementById('ysm-preview');
  const button = preview.querySelector('button');
  const link = preview.querySelector('a');
  const shadows = {none:'none',small:'0 2px 8px #0002',medium:'0 5px 18px #0003',large:'0 10px 30px #0004'};
  function refresh() {
    preview.style.backgroundColor = color('background') || '#fff';
    preview.style.color = color('text') || '#23282d';
    preview.style.borderColor = color('border') || '#dcdcde';
    preview.style.borderWidth = value('border_width') === '' ? '1px' : `${value('border_width')}px`;
    preview.style.borderRadius = value('radius') === '' ? '0' : `${value('radius')}px`;
    preview.style.boxShadow = shadows[value('shadow')] || 'none';
    preview.querySelector('h2').style.color = color('heading') || 'inherit';
    preview.querySelector('.ysm-muted').style.color = color('muted') || 'inherit';
    link.style.color = color('link') || 'inherit';
    button.style.backgroundColor = color('background') || '#fff';
    button.style.color = color('text') || '#23282d';
    button.style.borderColor = color('border') || 'currentColor';
    button.style.borderRadius = `${value('radius') || 0}px`;
  }
  form.querySelectorAll('input[type="color"]').forEach(picker => {
    const input = document.getElementById(picker.dataset.target);
    picker.addEventListener('input', () => { input.value = picker.value; refresh(); });
    input.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(input.value)) picker.value = input.value; });
  });
  form.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
  link.addEventListener('click', e => e.preventDefault());
  link.addEventListener('mouseenter', () => { if(color('link_hover')) link.style.color = color('link_hover'); });
  link.addEventListener('mouseleave', refresh);
  button.addEventListener('mouseenter', () => { if(color('hover_background')) button.style.backgroundColor = color('hover_background'); if(color('hover_text')) button.style.color = color('hover_text'); });
  button.addEventListener('mouseleave', refresh);
  document.querySelector('.ysm-delete')?.addEventListener('submit', e => { if (!confirm('Delete this style? Existing layouts using it will lose its appearance.')) e.preventDefault(); });
  refresh();
})();

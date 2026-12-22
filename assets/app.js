'use strict';
document.addEventListener('submit', (ev) => {
  const msg = ev.target.dataset.confirm;
  if (msg && !window.confirm(msg)) ev.preventDefault();
});
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-copy]');
  if (!btn) return;
  const el = document.getElementById(btn.dataset.copy);
  const items = [...el.querySelectorAll('code')].map((c) => c.textContent);
  try {
    await navigator.clipboard.writeText(items.length ? items.join('\n') : el.textContent);
    btn.textContent = 'Copiado';
  } catch {
    window.getSelection().selectAllChildren(el);
    btn.textContent = 'Selecionado, use Ctrl+C';
  }
});

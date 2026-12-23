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

// Formulário de lançamento: mostra só os campos do cartão ou da conta e sugere a categoria já usada na mesma descrição.
const form = document.getElementById('lancamento');
if (form) {
  const where = form.elements.where;
  const category = form.elements.category;
  const card = form.querySelector('[data-card]');
  const account = form.querySelector('[data-account]');
  if (where) {
    const sync = () => {
      const isCard = where.value.startsWith('k');
      if (card) card.hidden = !isCard;
      account.hidden = isCard;
    };
    where.addEventListener('change', sync);
    sync();
  }
  if (category) {
    const known = JSON.parse(form.dataset.suggest);
    let touched = category.value !== '';
    category.addEventListener('change', () => { touched = true; });
    form.elements.description.addEventListener('input', (ev) => {
      const id = known[ev.target.value];
      if (!touched && id && category.querySelector(`option[value="${id}"]`)) category.value = String(id);
    });
  }
}

// Relatórios: mostra só os campos do tipo de período escolhido.
const report = document.getElementById('relatorio');
if (report) {
  const sync = () => {
    for (const el of report.querySelectorAll('[data-periodo]')) el.hidden = el.dataset.periodo !== report.elements.periodo.value;
  };
  report.elements.periodo.addEventListener('change', sync);
  sync();
}

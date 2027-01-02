'use strict';
const TEXTS = JSON.parse(document.body.dataset.textos);

// A sessão acaba quando a última aba do sistema fecha. Cada página avisa o servidor quando abre e quando
// fecha, e cada aba usada no login guarda uma marca. Uma aba nova só entra se outra, ainda aberta, responder.
// Os usuários continuam conectados depois de fechar (data-fica); para eles, só o aviso de fim da sessão vale.
(() => {
  const token = document.body.dataset.aba;
  if (token === undefined) return;
  const MARK = 'gf-aba';
  if (token === '') {
    sessionStorage.setItem(MARK, '1');
    return;
  }
  const channel = new BroadcastChannel(MARK);
  const marked = () => sessionStorage.getItem(MARK) !== null;
  const body = (page) => new URLSearchParams({ _csrf: token, pagina: page });
  const leave = () => window.location.replace('index.php?r=entrar');
  let page = null;
  let answered = null;

  const register = async () => {
    const mine = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
    page = mine;
    for (let i = 0; i < 4 && page === mine; i++) {
      try {
        const r = await fetch('index.php?r=pagina.abrir', { method: 'POST', body: body(mine), keepalive: true, redirect: 'manual' });
        if (r.status === 403 && page === mine) leave();
        if (r.status < 500 && r.status !== 0) return;
      } catch { /* sem rede: tenta de novo */ }
      await new Promise((done) => { setTimeout(done, 2000); });
    }
  };
  const askOthers = () => new Promise((done) => {
    answered = () => done(true);
    for (const ms of [0, 400, 800]) setTimeout(() => channel.postMessage('alguem?'), ms);
    setTimeout(() => done(false), 1500);
  });

  // Aviso de fim da sessão. Quem decide o prazo é o servidor; aqui só se acompanha o relógio.
  const box = document.getElementById('fim-sessao');
  const [text, renew, login] = box.querySelectorAll('p, button, a');
  const title = document.title;
  const warnAt = Number(document.body.dataset.aviso) * 1000;
  let deadline = Date.now() + Number(document.body.dataset.resta) * 1000;
  let renews = !('ultima' in document.body.dataset);
  let checked = 0;
  let timer = null;
  const show = (message, ended) => {
    if (text.textContent !== message) text.textContent = message;
    renew.hidden = ended || !renews;
    login.hidden = !ended;
    box.hidden = false;
    document.title = (ended ? TEXTS.ended : TEXTS.ending) + ' · ' + title;
  };
  const end = () => {
    clearInterval(timer);
    timer = null;
    show(TEXTS.over, true);
  };
  const paint = () => {
    if (deadline - Date.now() > warnAt) {
      box.hidden = true;
      document.title = title;
      return;
    }
    const at = new Date(deadline).toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit' });
    show((renews ? TEXTS.endsAt : TEXTS.endsLast).replace('{hora}', at), false);
  };
  // Devolve falso se o servidor não respondeu.
  const ask = async (route, options) => {
    checked = Date.now();
    const r = await fetch('index.php?r=' + route, { redirect: 'manual', ...options }).catch(() => null);
    if (r && (r.type === 'opaqueredirect' || r.status === 403)) {
      end();
      return true;
    }
    if (!r || !r.ok) return false;
    const { resta, renova } = await r.json();
    deadline = Date.now() + resta * 1000;
    renews = renova;
    paint();
    return true;
  };
  const tick = async () => {
    const left = deadline - Date.now();
    if (left > warnAt) return;
    // Outra aba pode ter renovado: confere com o servidor antes de avisar, a cada minuto e no fim.
    if (Date.now() - checked > 60000 || left <= 0) {
      if (await ask('sessao.tempo') || timer === null) return;
    }
    if (deadline <= Date.now()) end();
    else paint();
  };
  const watch = () => {
    if (timer !== null) return;
    timer = setInterval(tick, 5000);
    tick();
  };
  renew.addEventListener('click', async () => {
    renew.disabled = true;
    if (!await ask('sessao.renovar', { method: 'POST', body: body('') })) {
      show(TEXTS.failed, false);
    } else if (timer !== null) {
      channel.postMessage({ fim: deadline, renova: renews });
    }
    renew.disabled = false;
  });
  document.addEventListener('visibilitychange', () => { if (!document.hidden && timer !== null) tick(); });

  const start = async () => {
    if ('fica' in document.body.dataset) {
      watch();
      return;
    }
    if (!marked()) {
      document.body.hidden = true;
      if (!await askOthers()) {
        try {
          await fetch('index.php?r=sair', { method: 'POST', body: body(''), redirect: 'manual' });
        } finally {
          leave();
        }
        return;
      }
      sessionStorage.setItem(MARK, '1');
      document.body.hidden = false;
    }
    register();
    watch();
  };

  channel.addEventListener('message', (ev) => {
    if (ev.data === 'alguem?' && marked()) channel.postMessage('sim');
    if (ev.data === 'sim' && answered) answered();
    if (ev.data.fim && timer !== null) {
      deadline = ev.data.fim;
      renews = ev.data.renova ?? renews;
      paint();
    }
  });
  window.addEventListener('pagehide', () => {
    if (page) navigator.sendBeacon('index.php?r=pagina.fechar', body(page));
    page = null;
  });
  window.addEventListener('pageshow', (ev) => { if (ev.persisted) start(); });
  if (document.prerendering) document.addEventListener('prerenderingchange', start, { once: true });
  else start();
})();

// A pasta app precisa estar fechada para a web. Se um arquivo dela abre, a página avisa.
for (const el of document.querySelectorAll('[data-aberta]')) {
  fetch(el.dataset.aberta, { cache: 'no-store', redirect: 'manual' })
    .then(async (r) => { if (r.ok && (await r.text()).includes('BEGIN CERTIFICATE')) el.hidden = false; })
    .catch(() => {});
}

// Lista obrigatória deixada em branco: mostra o texto próprio dela no lugar do aviso padrão do navegador.
document.addEventListener('invalid', (ev) => {
  if (ev.target.dataset.missing && ev.target.validity.valueMissing) ev.target.setCustomValidity(ev.target.dataset.missing);
}, true);
document.addEventListener('change', (ev) => {
  if (ev.target.dataset.missing) ev.target.setCustomValidity('');
});
document.addEventListener('submit', (ev) => {
  const msg = ev.target.dataset.confirm;
  if (msg && !window.confirm(msg)) ev.preventDefault();
});
// Dois cliques seguidos mandam um envio só. O servidor também confere (Once); aqui é para nem chegar lá.
const sent = new WeakSet();
document.addEventListener('submit', (ev) => {
  const form = ev.target;
  if (ev.defaultPrevented || form.method !== 'post') return;
  if (sent.has(form)) {
    ev.preventDefault();
    return;
  }
  sent.add(form);
  // Um download não troca de página, então o botão precisa voltar a valer.
  setTimeout(() => sent.delete(form), 3000);
});
window.addEventListener('pageshow', () => { for (const f of document.forms) sent.delete(f); });
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-copy]');
  if (!btn) return;
  const el = document.getElementById(btn.dataset.copy);
  const items = [...el.querySelectorAll('code')].map((c) => c.textContent);
  try {
    await navigator.clipboard.writeText(items.length ? items.join('\n') : el.textContent);
    btn.textContent = TEXTS.copied;
  } catch {
    window.getSelection().selectAllChildren(el);
    btn.textContent = TEXTS.selected;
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
  // Com mais de uma moeda no espaço, o rótulo do valor diz qual é, e a transferência entre moedas pede os dois valores.
  if (form.dataset.moedas) {
    const coins = JSON.parse(form.dataset.moedas);
    const { from, to } = form.elements;
    const incoming = form.querySelector('[data-entra]');
    const cost = form.querySelector('[data-custo]');
    const sale = form.querySelector('[data-venda]');
    const cryptos = (form.dataset.criptos ?? '').split(' ');
    const mark = (field, coin) => {
      const label = form.querySelector(`label[for="${field.id}"]`);
      label.dataset.text ??= label.textContent;
      label.textContent = label.dataset.text + (coin ? ` (${coin})` : '');
    };
    const sync = () => {
      const out = coins[where ? where.value : 'c' + from.value];
      const into = to ? coins['c' + to.value] : out;
      mark(form.elements.amount, out);
      // O custo só existe quando entra criptomoeda de fora, não entre carteiras da mesma.
      if (cost) cost.hidden = !cryptos.includes(into) || (to && out === into);
      // Na troca por outra cripto, o valor é o custo da que entra.
      if (sale) sale.hidden = !cryptos.includes(out) || Boolean(to && cryptos.includes(into));
      if (!incoming) return;
      const differs = Boolean(out && into && out !== into);
      incoming.hidden = !differs;
      form.elements.amount_to.required = differs;
      mark(form.elements.amount_to, into);
    };
    for (const el of [where, from, to]) el?.addEventListener('change', sync);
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

// Registro de veículo: mostra só os campos do cartão ou da conta, e nenhum deles quando o gasto fica fora das contas.
const log = document.getElementById('registro');
if (log?.elements.outside) {
  const { outside, where } = log.elements;
  const sync = () => {
    const isCard = where.value.startsWith('k');
    log.querySelector('[data-contas]').hidden = outside.checked;
    log.querySelector('[data-card]').hidden = !isCard;
    log.querySelector('[data-account]').hidden = isCard;
    where.required = !outside.checked;
  };
  for (const el of [outside, where]) el.addEventListener('change', sync);
  const { expense } = log.elements;
  if (expense) {
    const name = () => {
      log.querySelector('[data-outra]').hidden = expense.value !== 'outra';
      log.elements.expense_name.required = expense.value === 'outra';
    };
    expense.addEventListener('change', name);
    name();
  }
  // Manutenção sem custo não tem conta. Se o total deixar de ser zero, a marca que entrou sozinha sai.
  let auto = false;
  const free = (ev) => {
    const zero = /^0+([.,]0*)?$/.test(ev.target.value.trim());
    if (zero === outside.checked || (!zero && !auto)) return;
    outside.checked = auto = zero;
    sync();
  };
  outside.addEventListener('change', () => { auto = false; });
  for (const type of ['input', 'change']) log.elements.total?.addEventListener(type, free);
  sync();
}
if (log) autoValues(log);

// Contas do registro de veículo: o terceiro valor de cada combustível e o total da nota de manutenção.
function autoValues(f) {
  const digits = Number(f.dataset.casas);
  const point = f.dataset.ponto;
  const group = point === ',' ? '.' : ',';
  const cents = 10 ** digits;
  // Lê como o servidor (Money::parse e Vehicles::volume). null: vazio ou ainda sem sentido.
  const decimal = (s) => (/^\d+([.,]\d{1,3})?$/.test(s) ? Number(s.replace(',', '.')) : null);
  const money = (s) => {
    let sum = 0;
    for (let p of s.split('+')) {
      if (new RegExp(`^[1-9]\\d{0,2}(\\${group}\\d{3})+(\\${point}\\d+)?$`).test(p)) {
        if (digits >= 3 && !p.includes(point)) return null;
        p = p.replaceAll(group, '');
      }
      p = p.replace(',', '.');
      if (!/^\d+(\.\d+)?$/.test(p) || (p.split('.')[1] ?? '').length > digits) return null;
      sum += Math.round(Number(p) * cents);
    }
    return sum;
  };
  const read = (el, parse, text = el.value) => parse(text.replace(/US\$|R\$|€|£|\s|[.,]$/g, ''));
  const plain = (n) => {
    const [a, b] = (n / cents).toFixed(digits).split('.');
    return a.replace(/\B(?=(\d{3})+$)/g, group) + (b ? point + b : '');
  };

  const last = JSON.parse(f.dataset.precos ?? '{}');
  for (let i = 1; f.elements[`unit${i}`]; i++) {
    const [liters, unit, value] = ['liters', 'unit', 'value'].map((n) => f.elements[n + i]);
    const all = [liters, unit, value];
    // Num registro pronto, o preço é o calculado: os litros e o total são os da nota.
    let result = all.every((el) => el.value) ? unit : null;
    const fill = () => {
      const l = read(liters, decimal);
      const u = read(unit, decimal);
      const v = read(value, money);
      let out = '';
      if (result === value && l && u) out = plain(Math.round((Math.round(l * 1000) * Math.round(u * 1000) * cents) / 1e6));
      if (result === unit && l && v) out = (v / cents / l).toFixed(3).replace('.', point);
      if (result === liters && u && v) out = (v / cents / u).toFixed(3).replace(/\.?0+$/, '').replace('.', point);
      result.value = out;
    };
    for (const el of all) {
      el.addEventListener('input', () => {
        if (result === el) {
          // A pessoa apagou o valor calculado: espera ela digitar outro.
          if (!el.value) return;
          result = el === unit ? liters : unit;
        } else {
          const others = all.filter((o) => o !== result && o.value);
          // Sem dois valores digitados, o que foi calculado deixa de valer.
          if (result && others.length < 2) {
            result.value = '';
            result = null;
          }
          if (!result) {
            if (others.length < 2) return;
            result = all.find((o) => !others.includes(o)) ?? unit;
          }
        }
        fill();
      });
    }
    // O último preço do combustível vale como digitado, mas acompanha a troca de combustível até a pessoa mexer nele.
    const fuel = f.elements[`fuel${i}`];
    let suggested = unit.value !== '' && unit.value === last[fuel.value];
    const suggest = () => {
      if (result === unit || (unit.value && !suggested)) return;
      unit.value = last[fuel.value] ?? '';
      unit.dispatchEvent(new Event('input'));
      suggested = true;
    };
    unit.addEventListener('input', () => { suggested = false; });
    fuel.addEventListener('change', suggest);
    suggest();
  }

  const { total } = f.elements;
  const prices = [...f.elements].filter((el) => /^(other_)?price\d+$/.test(el.name));
  if (!total || !prices.length) return;
  // O serviço de cada valor: a caixa marcada na lista ou o nome digitado.
  const pair = (el) => f.elements[el.name.replace('other_price', 'other').replace(/^price/, 'service')];
  const listed = () => prices.filter((el) => (pair(el).type === 'checkbox' ? pair(el).checked : pair(el).value.trim() || el.value));
  const add = () => listed().reduce((s, el) => s + (read(el, money) ?? 0), 0);
  // O total digitado só fica enquanto algum serviço está sem valor e a soma cabe nele; nos outros casos vale a soma.
  let typed = total.value;
  const refresh = () => {
    const used = listed();
    const sum = add();
    const hand = read(total, money, typed);
    const open = !used.length || used.some((el) => !el.value.trim());
    if (hand !== null && open && hand >= sum) total.value = typed;
    else total.value = used.some((el) => el.value.trim()) ? plain(sum) : '';
  };
  total.addEventListener('input', () => { typed = total.value; });
  for (const el of prices) {
    el.addEventListener('input', refresh);
    pair(el).addEventListener('input', refresh);
    // Só ao sair do campo, porque "0" pode ser o começo de "0,50".
    el.addEventListener('change', () => total.dispatchEvent(new Event('change')));
  }
}

// Carteira nova: a lista de criptomoedas só aparece com a caixa marcada.
const wallet = document.getElementById('carteira');
if (wallet?.elements.cripto) {
  const sync = () => {
    const crypto = wallet.elements.cripto.checked;
    for (const el of wallet.querySelectorAll('[data-cripto]')) el.hidden = (el.dataset.cripto === '1') !== crypto;
    wallet.elements.moeda.required = crypto;
  };
  wallet.elements.cripto.addEventListener('change', sync);
  sync();
}

// Trocar o idioma troca a moeda. O campo "visto" diz ao servidor que a pessoa viu a troca e pôde escolher outra.
const language = document.getElementById('idioma');
if (language) {
  const seen = document.createElement('input');
  seen.type = 'hidden';
  seen.name = 'visto';
  seen.value = '1';
  language.append(seen);
  language.elements.idioma.addEventListener('change', () => {
    language.elements.moeda.value = JSON.parse(language.dataset.moedas)[language.elements.idioma.value];
  });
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

// A barra de status do celular acompanha a cor do menu.
function paintBar() {
  const side = document.querySelector('.side');
  document.querySelector('meta[name=theme-color]').content = getComputedStyle(side).backgroundColor;
}
paintBar();

// Aparência: mostra o tema escolhido antes de salvar.
const look = document.getElementById('aparencia');
if (look) {
  const dark = document.getElementById('escuro');
  look.addEventListener('change', () => {
    document.documentElement.dataset.tema = look.elements.tema.value;
    dark.media = { auto: '(prefers-color-scheme: dark)', claro: 'not all', escuro: 'all' }[look.elements.modo.value];
    paintBar();
  });
}

// Celular: nas tabelas largas cada linha vira um bloco, e cada valor leva o título da coluna.
for (const table of document.querySelectorAll('table.stack')) {
  const titles = [...table.querySelectorAll('thead th')].map((th) => (th.querySelector('.sr') ? '' : th.textContent.trim()));
  for (const row of table.querySelectorAll('tbody tr, tfoot tr')) {
    let i = 0;
    for (const cell of row.cells) {
      if (titles[i]) cell.dataset.label = titles[i];
      i += cell.colSpan;
    }
  }
}

// O teclado numérico do celular não tem o sinal de mais, usado para somar valores no lançamento.
const amount = form?.elements.amount;
if (amount && window.matchMedia('(pointer: coarse)').matches) {
  const box = document.createElement('div');
  const plus = document.createElement('button');
  box.className = 'plus';
  plus.type = 'button';
  plus.className = 'btn alt';
  plus.textContent = '+';
  plus.setAttribute('aria-label', TEXTS.plus);
  amount.replaceWith(box);
  box.append(amount, plus);
  plus.addEventListener('click', () => {
    amount.setRangeText('+', amount.selectionStart, amount.selectionEnd, 'end');
    amount.focus();
  });
}

// Passar ou tocar no gráfico mostra os valores do período embaixo dele.
for (const g of document.querySelectorAll('[data-grafico]')) {
  const out = g.querySelector('output');
  const last = out.textContent;
  g.addEventListener('pointerover', (e) => { if (e.target.dataset.t) out.textContent = e.target.dataset.t; });
  g.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') out.textContent = last; });
}

// O sistema instalado abre sem a barra do navegador. O service worker só mostra a página "sem internet".
if (navigator.serviceWorker && document.querySelector('link[rel=manifest]')) navigator.serviceWorker.register('sw.js').catch(() => {});

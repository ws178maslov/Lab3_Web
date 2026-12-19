'use strict';

const $ = (selector) => document.querySelector(selector);
const node = (tag, text, classes) => {
  const element = document.createElement(tag);
  if (text !== undefined) element.textContent = text;
  if (classes) element.className = classes;
  return element;
};
const button = (text, run) => {
  const element = node('button', text, 'button');
  element.type = 'button';
  element.addEventListener('click', run);
  return element;
};

let session;
async function api(path, method = 'GET', data) {
  const response = await fetch('/api/' + path, {
    method,
    headers: data ? { 'Content-Type': 'application/json', 'X-CSRF-Token': session.csrf } : {},
    body: data ? JSON.stringify(data) : undefined
  });
  const result = await response.json();
  if (!response.ok) throw new Error(result.error || 'Ошибка запроса.');
  return result;
}

function status(element, message, error = false) {
  element.textContent = message;
  element.classList.toggle('error-text', error);
}

function bind(form, handler) {
  if (!form) return;
  const output = form.querySelector('[role="status"]');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(form));
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      await handler(data, output);
    } catch (error) {
      status(output, error.message, true);
    } finally {
      submit.disabled = false;
    }
  });
}

function readGuestCart() {
  try {
    const value = JSON.parse(localStorage.getItem('ryadom-guest-cart') || '[]');
    return Array.isArray(value) ? value.filter(Number.isInteger).slice(0, 100) : [];
  } catch {
    return [];
  }
}

function savedGuestCart(ids) {
  localStorage.setItem('ryadom-guest-cart', JSON.stringify(ids));
}

const money = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB' });
let allPrograms = [];
let cartIds = [];
let cartReady = false;
let cartQueue = Promise.resolve();
const cartError = $('#basket-status');

function renderCart() {
  const container = $('#basket-items');
  if (!container) return;
  container.replaceChildren();
  const items = allPrograms.filter((item) => cartIds.includes(Number(item.id)));
  for (const item of items) {
    const row = node('li');
    row.append(node('span', item.name + ' · ' + money.format(item.price)),
      button('Убрать', () => changeCart(item.id, false)));
    container.append(row);
  }
  $('#basket-total').textContent = items.length
    ? 'Итого: ' + money.format(items.reduce((total, item) => total + Number(item.price), 0))
    : 'Список пуст.';
}

function changeCart(id, add) {
  cartQueue = cartQueue.then(async () => {
    if (!cartReady) return;
    const ids = new Set(cartIds);
    if (add) ids.add(Number(id));
    else ids.delete(Number(id));
    const selected = [...ids];
    if (session.user) {
      const result = await api('cart', 'PUT', { ids: selected });
      cartIds = result.items.map((row) => Number(row.id));
    } else {
      savedGuestCart(selected);
      cartIds = selected;
    }
    status(cartError, add ? 'Программа добавлена.' : 'Программа убрана.');
    renderCart();
  }).catch((error) => status(cartError, error.message, true));
}

function renderPrograms(items) {
  const target = $('#live-programs');
  target.replaceChildren();
  for (const category of new Set(items.map((item) => item.category_id))) {
    const rows = items.filter((item) => item.category_id === category);
    const section = node('section', undefined, 'content-section');
    section.id = 'group-' + category;
    const grid = node('div', undefined, 'program-grid');
    for (const item of rows) {
      const article = node('article', undefined, 'card card_left');
      if (['first', 'second', 'third'].includes(item.image)) {
        const image = node('img');
        image.src = 'https://raw.githubusercontent.com/devxsameer/figma-landing-page/main/resources/communities/' + item.image + '.png';
        image.alt = '';
        article.append(image);
      }
      const details = node('details');
      details.append(node('summary', 'О программе'), node('p', item.description));
      details.addEventListener('toggle', () => {
        if (details.open) api('view', 'POST', { id: Number(item.id) })
          .catch((error) => status($('#program-status'), error.message, true));
      });
      const add = button('В список', () => changeCart(item.id, true));
      add.disabled = !cartReady;
      article.append(node('h3', item.name), node('p', item.short_description), details,
        node('p', Number(item.price) ? money.format(item.price) : 'Бесплатное участие'), add);
      grid.append(article);
    }
    section.append(node('h2', rows[0].category), grid);
    target.append(section);
  }
}

async function setupPrograms() {
  if (!$('#live-programs')) return;
  const catalog = await api('programs');
  allPrograms = catalog.items;
  cartIds = readGuestCart();
  if (session.user) {
    let stored = await api('cart');
    if (cartIds.length) {
      const ids = [...new Set([...stored.items.map((item) => Number(item.id)), ...cartIds])].slice(0, 100);
      stored = await api('cart', 'PUT', { ids });
      savedGuestCart([]);
    }
    cartIds = stored.items.map((item) => Number(item.id));
  }
  cartReady = true;
  renderPrograms(allPrograms);
  renderCart();
  status(document.querySelector('#program-status'), '');
  if (/^#group-[1-3]$/.test(location.hash)) $(location.hash)?.scrollIntoView();
  bind($('#program-search'), async (data, output) => {
    const term = data.query.trim();
    const items = term ? (await api('search?q=' + encodeURIComponent(term))).items : allPrograms;
    renderPrograms(items);
    status(output, term ? 'Найдено программ: ' + items.length : '');
  });
}

const statusNames = { new: 'Новое', in_progress: 'В работе', resolved: 'Решено' };

function fillList(id, entries, empty) {
  $(id).replaceChildren(...(entries.length ? entries : [empty]).map((value) => node('li', value)));
}

async function setupAccount() {
  if (!$('#profile-form')) return;
  if (!session.user) {
    $('#account-guest').hidden = false;
    return;
  }
  const [profile, feedback, actions] = await Promise.all(['profile', 'feedback', 'actions'].map((path) => api(path)));
  $('#account-content').hidden = false;
  const form = $('#profile-form');
  form.elements.name.value = profile.profile.name;
  form.elements.email.value = profile.profile.email;
  $('#last-login').textContent = 'Последний вход: ' + (profile.profile.last_login || '—');
  const renderActions = (items) => fillList('#action-list', items.map((item) => item.created_at + ' · ' + item.action), 'Действий пока нет.');
  renderActions(actions.items);
  fillList('#feedback-list', feedback.items.map((item) => item.subject + ' · ' + statusNames[item.status] + ' — ' + item.message), 'Обращений пока нет.');
  fillList('#search-list', profile.searches, 'Запросов пока нет.');
  fillList('#view-list', profile.viewed, 'Просмотров пока нет.');
  bind(form, async (data, output) => {
    status(output, (await api('profile', 'PUT', data)).message);
    renderActions((await api('actions')).items);
  });
  bind($('#password-form'), async (data, output) => {
    status(output, (await api('password', 'PUT', data)).message);
    $('#password-form').reset();
    renderActions((await api('actions')).items);
  });
  bind($('#logout-form'), async () => {
    await api('logout', 'POST', {});
    location.assign('help.html#login');
  });
  $('#admin-link').hidden = session.user.role !== 'admin';
}

function select(options, current) {
  const control = node('select');
  for (const [value, label] of options) {
    const option = node('option', label);
    option.value = value;
    option.selected = String(current) === String(value);
    control.append(option);
  }
  return control;
}

async function setupAdmin() {
  const form = $('#admin-program');
  if (!form) return;
  if (session.user?.role !== 'admin') {
    status($('#page-status'), 'Войдите как администратор.', true);
    return;
  }
  const sort = $('#admin-sort');
  const output = $('#page-status');
  const run = async (operation) => {
    try {
      await operation();
    } catch (error) {
      status(output, error.message, true);
    }
  };
  const load = async () => {
    const data = await api('admin?sort=' + sort.value);
    const category = form.elements.category_id;
    const categories = data.categories.map((row) => [row.id, row.name]);
    category.replaceChildren(...select(categories, category.value).children);
    const programs = $('#admin-programs');
    programs.replaceChildren();
    for (const item of data.programs) {
      const row = node('li');
      const edit = button('Изменить', () => {
        for (const key of ['id', 'category_id', 'name', 'short_description', 'description', 'price']) {
          form.elements[key].value = item[key];
        }
        form.elements.available.checked = Number(item.available) === 1;
        form.elements.name.focus();
      });
      const remove = button('Удалить', () => run(async () => {
        if (!confirm('Удалить программу «' + item.name + '»?')) return;
        const result = await api('admin/program', 'DELETE', { id: item.id });
        if (String(item.id) === form.elements.id.value) form.reset();
        status(output, result.message);
        await load();
      }));
      row.append(node('span', item.name + ' · ' + item.category), edit, remove);
      programs.append(row);
    }
    $('#admin-users').replaceChildren(...data.users.map((user) => {
      const row = node('li');
      row.append(node('span', user.name + ' · ' + user.email));
      const control = select([['user', 'Пользователь'], ['admin', 'Администратор']], user.role);
      control.setAttribute('aria-label', 'Роль ' + user.name);
      control.disabled = Number(user.id) === Number(session.user.id);
      control.addEventListener('change', () => run(async () => {
        try {
          status(output, (await api('admin/user', 'PUT', { id: user.id, role: control.value })).message);
        } catch (error) {
          control.value = user.role;
          throw error;
        }
        await load();
      }));
      row.append(control);
      return row;
    }));
    $('#admin-feedback').replaceChildren(...data.feedback.map((item) => {
      const row = node('li');
      row.append(node('span', item.subject + ' · ' + item.name + ' · ' + item.email + ' — ' + item.message + (item.rating ? ' · ' + item.rating + '/5' : '')));
      const control = select(Object.entries(statusNames), item.status);
      control.setAttribute('aria-label', 'Статус обращения ' + item.id);
      control.addEventListener('change', () => run(async () => {
        try {
          status(output, (await api('admin/feedback', 'PUT', { id: item.id, status: control.value })).message);
        } catch (error) {
          control.value = item.status;
          throw error;
        }
        await load();
      }));
      row.append(control);
      return row;
    }));
  };

  bind(form, async (data, formStatus) => {
    status(formStatus, (await api('admin/program', data.id ? 'PUT' : 'POST', data)).message);
    form.reset();
    await load();
  });
  sort.addEventListener('change', () => run(load));
  await load();
  $('#admin-content').hidden = false;
}

function setupHelp() {
  bind($('#registration form'), async (data, output) => {
    status(output, (await api('register', 'POST', data)).message);
    $('#registration form').reset();
  });
  bind($('#login form'), async (data, output) => {
    const result = await api('login', 'POST', data);
    session.csrf = result.csrf;
    status(output, result.message);
    location.assign('account.html');
  });
  bind($('#feedback form'), async (data, output) => {
    status(output, (await api('feedback', 'POST', data)).message);
    $('#feedback form').reset();
  });
}

async function init() {
  if (location.protocol === 'file:') {
    const target = $('#page-status') || $('#program-status') || $('#backend-info');
    if (target) status(target, 'Откройте сайт через локальный PHP-сервер. Команда запуска есть в README.', true);
    return;
  }
  try {
    session = await api('session');
    if (session.user && $('#f-name')) {
      $('#f-name').value = session.user.name;
      $('#f-email').value = session.user.email;
    }
    setupHelp();
    await setupPrograms();
    await setupAccount();
    await setupAdmin();
  } catch (error) {
    const target = $('#page-status') || $('#program-status') || $('#backend-info');
    if (target) status(target, error.message, true);
  }
}
init();

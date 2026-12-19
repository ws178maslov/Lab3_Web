const menuButton = document.querySelector('.header__toggle');
const navigation = document.querySelector('#navigation');

function setMenu(open) {
  menuButton.setAttribute('aria-expanded', String(open));
  menuButton.setAttribute('aria-label', open ? 'Закрыть меню' : 'Открыть меню');
  menuButton.textContent = open ? '×' : '☰';
}

menuButton.dataset.ready = '';
menuButton.addEventListener('click', () => setMenu(menuButton.getAttribute('aria-expanded') === 'false'));
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
    setMenu(false);
    menuButton.focus();
  }
});
navigation.addEventListener('click', (event) => {
  if (event.target.closest('a')) setMenu(false);
});

const slides = [
  ['Большие перемены', 'начинаются рядом', 'Помогаем детям, пожилым людям и семьям в трудной ситуации.', 'help.html', 'Помочь'],
  ['Добрые дела', 'для тех, кто рядом', 'Выберите одно из трёх направлений работы фонда.', 'programs.html', 'Смотреть программы'],
  ['Ваше время', 'может помочь', 'Присоединяйтесь к волонтёрам фонда и выберите посильную задачу.', 'help.html#feedback', 'Стать волонтёром']
];

const dots = document.querySelectorAll('[data-slide]');
dots.forEach((dot) => dot.addEventListener('click', () => {
  const [line, accent, copy, url, label] = slides[Number(dot.dataset.slide)];
  const hero = document.querySelector('.hero__copy');
  hero.querySelector('h1').firstChild.nodeValue = line + ' ';
  hero.querySelector('h1 span').textContent = accent;
  hero.querySelector('p').textContent = copy;
  const link = hero.querySelector('a');
  link.href = url;
  link.textContent = label;
  dots.forEach((item) => item.setAttribute('aria-pressed', String(item === dot)));
}));

const registration = document.querySelector('#registration form');
if (registration) {
  const password = registration.elements.password;
  const confirmation = registration.elements.password_confirm;
  registration.addEventListener('input', () => {
    const mismatch = confirmation.value && confirmation.value !== password.value;
    confirmation.setCustomValidity(mismatch ? 'Пароли должны совпадать.' : '');
  });
}

document.querySelectorAll('[data-topic]').forEach((link) => link.addEventListener('click', () => {
  document.querySelector('#f-subject').value = link.dataset.topic;
}));

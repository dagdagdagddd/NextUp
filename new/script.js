let profileButton = document.querySelector('#profileButton');
let authOverlay = document.querySelector('#authOverlay');
let authClose = document.querySelector('#authClose');
let authForm = document.querySelector('#authForm');
let authSwitch = document.querySelector('#authSwitch');
let authSwitchPrompt = document.querySelector('#authSwitchPrompt');
let authTitle = document.querySelector('#authTitle');
let authSubmit = document.querySelector('.auth-submit');
let authName = document.querySelector('#authName');
let authNameLabel = document.querySelector('.auth-name-label');
let authPassword = document.querySelector('#authPassword');
let authMessage = document.querySelector('#authMessage');
let isRegistration = false;

profileButton.addEventListener('click', function() {
    authOverlay.classList.add('is-open');
    authOverlay.setAttribute('aria-hidden', 'false');
    document.querySelector('#authEmail').focus();
});

function closeAuth() {
    authOverlay.classList.remove('is-open');
    authOverlay.setAttribute('aria-hidden', 'true');
    authMessage.textContent = '';
}

authClose.addEventListener('click', closeAuth);
authOverlay.addEventListener('click', function(event) {
    if (event.target === authOverlay) closeAuth();
});
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && authOverlay.classList.contains('is-open')) closeAuth();
});

authSwitch.addEventListener('click', function() {
    isRegistration = !isRegistration;
    authTitle.textContent = isRegistration ? 'Регистрация' : 'Вход';
    authSubmit.textContent = isRegistration ? 'Создать аккаунт' : 'Войти';
    authSwitchPrompt.textContent = isRegistration ? 'Уже есть аккаунт?' : 'Нет аккаунта?';
    authSwitch.textContent = isRegistration ? 'Войти' : 'Зарегистрироваться';
    authName.hidden = !isRegistration;
    authNameLabel.hidden = !isRegistration;
    authName.required = isRegistration;
    authPassword.autocomplete = isRegistration ? 'new-password' : 'current-password';
    authMessage.textContent = '';
});

authForm.addEventListener('submit', function(event) {
    event.preventDefault();
    authMessage.textContent = isRegistration
        ? 'Форма готова. Для создания аккаунта подключите сервер.'
        : 'Форма готова. Для проверки входа подключите сервер.';
});

let profileButton = document.querySelector('#profileButton');
let authOverlay = document.querySelector('#authOverlay');
let authClose = document.querySelector('#authClose');
let authMessage = document.querySelector('#authMessage');
let authForm = document.querySelector('#authForm');
let authPassword = document.querySelector('#authPassword');

let guest = document.querySelector('#guest');
let profile = document.querySelector('#profile');
let logout = document.querySelector('#logout');
let token = '';

let action = document.querySelector('#authAction');
let title = document.querySelector('#authTitle');
let description = document.querySelector('#authDescription');
let nameInput = document.querySelector('#authName');
let nameLabel = document.querySelector('#authNameLabel');
let submit = authForm.querySelector('.auth-submit');
let promptText = document.querySelector('#authSwitchPrompt');
let switchButton = document.querySelector('#authSwitch');
let emailInput = document.querySelector('#authEmail');
let togglePassword = document.querySelector('#togglePassword');
let verification = document.querySelector('#verification');
let codeForm = document.querySelector('#codeForm');
let codeInput = document.querySelector('#authCode');
let codeTime = document.querySelector('#codeTime');
let resend = document.querySelector('#resend');
let cancelCode = document.querySelector('#cancelCode');
let confirmCode = codeForm.querySelector('.auth-submit');
let pending = null;
let busy = false;
let timer;

function setPasswordVisible(visible) {
    authPassword.type = visible ? 'text' : 'password';
    let label = visible ? 'Скрыть пароль' : 'Показать пароль';
    togglePassword.setAttribute('aria-label', label);
    togglePassword.title = label;
}

togglePassword.addEventListener('click', function() {
    setPasswordVisible(authPassword.type === 'password');
});

function showForm() {
    let register = action.value === 'register';
    nameInput.hidden = !register;
    nameInput.disabled = !register;
    nameInput.required = register;
    nameLabel.hidden = !register;
    title.textContent = register ? 'Регистрация' : 'Вход';
    description.textContent = register
        ? 'Пришлём код для подтверждения почты.'
        : 'Введите почту и пароль. Затем подтвердите вход кодом из письма.';
    authPassword.autocomplete = register ? 'new-password' : 'current-password';
    promptText.textContent = register ? 'Уже есть аккаунт?' : 'Нет аккаунта?';
    switchButton.textContent = register ? 'Войти' : 'Зарегистрироваться';
    setPasswordVisible(false);
}

switchButton.addEventListener('click', function() {
    action.value = action.value === 'login' ? 'register' : 'login';
    authMessage.textContent = '';
    authPassword.value = '';
    showForm();
    (nameInput.hidden ? emailInput : nameInput).focus();
});

function updateTimer() {
    let seconds = Math.max(0, Math.ceil((pending.expires - Date.now()) / 1000));
    let wait = Math.max(0, Math.ceil((pending.nextSend - Date.now()) / 1000));
    let minutes = Math.floor(seconds / 60);
    let rest = String(seconds % 60).padStart(2, '0');

    codeTime.textContent = 'Код действует ещё ' + minutes + ':' + rest;
    if (!seconds || !pending.attempts) {
        codeTime.textContent = !seconds ? 'Срок действия кода истёк' : 'Попытки закончились';
    }
    codeInput.disabled = !seconds || !pending.attempts;
    confirmCode.disabled = busy || codeInput.disabled;
    resend.disabled = busy || wait > 0;
    resend.textContent = wait ? 'Повторная отправка через ' + wait + ' с' : 'Отправить код ещё раз';
    if (codeInput.disabled && !wait) {
        clearInterval(timer);
    }
}

function showState(result) {
    clearInterval(timer);
    pending = result.pending;
    let user = result.user;
    profile.hidden = !user;
    guest.hidden = Boolean(user || pending);
    verification.hidden = !pending;
    profileButton.classList.toggle('signed-in', Boolean(user));
    document.querySelector('#profileName').textContent = user ? user.name : '';
    document.querySelector('#profileEmail').textContent = user ? user.email : '';
    document.querySelector('#codeEmail').textContent = pending ? pending.email : '';
    codeInput.value = '';

    if (user) {
        title.textContent = 'Мой профиль';
        authForm.reset();
        action.value = 'login';
        if (authOverlay.open) logout.focus();
    } else if (pending) {
        action.value = pending.action;
        emailInput.value = pending.email;
        title.textContent = 'Код из письма';
        confirmCode.textContent = pending.action === 'register' ? 'Создать аккаунт' : 'Войти';
        pending.expires = Date.now() + pending.expiresIn * 1000;
        pending.nextSend = Date.now() + pending.wait * 1000;
        timer = setInterval(updateTimer, 1000);
        updateTimer();
        if (authOverlay.open) codeInput.focus();
    } else {
        showForm();
    }
}

function setBusy(value) {
    busy = value;
    for (let button of [submit, logout, switchButton, cancelCode, resend, confirmCode]) {
        button.disabled = busy;
    }
    submit.textContent = busy ? 'Подождите…' : 'Получить код';
    if (pending) updateTimer();
}

async function request(data) {
    if (busy) return;
    setBusy(true);
    authMessage.textContent = '';
    try {
        let options = {cache: 'no-store'};
        if (data) {
            data.set('token', token);
            options.method = 'POST';
            options.body = data;
        }
        let response = await fetch('auth.php', options);
        let result = await response.json();
        token = result.token;
        setBusy(false);
        showState(result);
        authMessage.textContent = result.message;
    } catch (error) {
        setBusy(false);
        authMessage.textContent = 'Сервер недоступен. Откройте сайт через localhost и повторите попытку.';
    }
}

function sendAction(value) {
    let data = new FormData();
    data.set('action', value);
    return request(data);
}

profileButton.addEventListener('click', function() {
    authOverlay.showModal();
    if (pending) {
        updateTimer();
        (codeInput.disabled ? resend : codeInput).focus();
    } else if (!guest.hidden) {
        (nameInput.hidden ? emailInput : nameInput).focus();
    } else {
        logout.focus();
    }
    if (!token) request();
});

authClose.addEventListener('click', () => authOverlay.close());
authOverlay.addEventListener('click', function(event) {
    if (event.target === authOverlay) authOverlay.close();
});

authOverlay.addEventListener('close', function() {
    authMessage.textContent = '';
    authPassword.value = '';
    codeInput.value = '';
    setPasswordVisible(false);
    profileButton.focus();
});

authForm.addEventListener('submit', function(event) {
    event.preventDefault();
    let data = new FormData(authForm);
    authPassword.value = '';
    setPasswordVisible(false);
    request(data);
});

codeForm.addEventListener('submit', function(event) {
    event.preventDefault();
    request(new FormData(codeForm));
});

cancelCode.addEventListener('click', async function() {
    await sendAction('cancel');
    if (!guest.hidden) emailInput.focus();
});
resend.addEventListener('click', () => sendAction('resend'));
logout.addEventListener('click', () => sendAction('logout'));

showForm();
request();

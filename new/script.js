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

function showForm() {
    let register = action.value === 'register';
    nameInput.hidden = !register;
    nameInput.disabled = !register;
    nameInput.required = register;
    nameLabel.hidden = !register;

    if (register) {
        title.textContent = 'Регистрация';
        description.textContent = 'Создайте аккаунт NextUp';
        authPassword.autocomplete = 'new-password';
        submit.textContent = 'Создать аккаунт';
        promptText.textContent = 'Уже есть аккаунт?';
        switchButton.textContent = 'Войти';
    } else {
        title.textContent = 'Вход';
        description.textContent = 'Войдите в свой аккаунт NextUp';
        authPassword.autocomplete = 'current-password';
        submit.textContent = 'Войти';
        promptText.textContent = 'Нет аккаунта?';
        switchButton.textContent = 'Зарегистрироваться';
    }
}

switchButton.addEventListener('click', function() {
    action.value = action.value === 'login' ? 'register' : 'login';
    authMessage.textContent = '';
    authPassword.value = '';
    showForm();
});


function showUser(user) {
    if (user) {
        guest.hidden = true;
        profile.hidden = false;
        title.textContent = 'Мой профиль';
        document.querySelector('#profileName').textContent = user.name;
        document.querySelector('#profileEmail').textContent = user.email;
        profileButton.classList.add('signed-in');
        authForm.reset();
    } else {
        profile.hidden = true;
        guest.hidden = false;
        profileButton.classList.remove('signed-in');
        showForm();
    }
}

async function request(data) {
    submit.disabled = true;
    logout.disabled = true;
    switchButton.disabled = true;
    authMessage.textContent = '';

    try {
        let response;
        if (data) {
            data.set('token', token);
            response = await fetch('auth.php', {method: 'POST', body: data});
        } else {
            response = await fetch('auth.php', {cache: 'no-store'});
        }

        let result = await response.json();
        token = result.token;
        showUser(result.user);
        authMessage.textContent = result.message;
    } catch (error) {
        authMessage.textContent = 'Сервер недоступен. Откройте сайт через localhost и повторите попытку.';
    } finally {
        submit.disabled = false;
        logout.disabled = false;
        switchButton.disabled = false;
    }
}

profileButton.addEventListener('click', function() {
    authOverlay.showModal();
    if (profile.hidden) {
        if (nameInput.hidden) {
            document.querySelector('#authEmail').focus();
        } else {
            nameInput.focus();
        }
    }
});

authClose.addEventListener('click', function() {
    authOverlay.close();
});

authOverlay.addEventListener('click', function(event) {
    if (event.target === authOverlay) {
        authOverlay.close();
    }
});

authOverlay.addEventListener('close', function() {
    authMessage.textContent = '';
    authPassword.value = '';
    profileButton.focus();
});

authForm.addEventListener('submit', function(event) {
    event.preventDefault();
    let data = new FormData(authForm);
    request(data);
    authPassword.value = '';
});

logout.addEventListener('click', function() {
    let data = new FormData();
    data.set('action', 'logout');
    action.value = 'login';
    request(data);
});

request();

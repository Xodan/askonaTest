(function () {
    'use strict';

    var h = React.createElement;
    var useState = React.useState;
    var useEffect = React.useEffect;

    var csrfToken = '';

    function api(method, path, body) {
        var headers = { 'Accept': 'application/json' };
        var options = { method: method, credentials: 'same-origin', headers: headers };

        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = csrfToken;
            options.body = JSON.stringify(body || {});
        }

        return fetch(path, options).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (payload) {
                if (res.ok) {
                    return payload && payload.data ? payload.data : {};
                }
                var err = (payload && payload.error) || {};
                var error = new Error(err.message || 'Не удалось выполнить запрос');
                error.code = err.code || 'error';
                error.status = res.status;
                error.details = err.details || {};
                throw error;
            });
        });
    }

    function refreshCsrf() {
        return api('GET', '/api/csrf').then(function (data) {
            csrfToken = data.csrf_token || '';
            return csrfToken;
        });
    }

    function FieldError(props) {
        if (!props.message) {
            return null;
        }
        return h('div', { className: 'field-error' }, props.message);
    }

    function Alert(props) {
        if (!props.message) {
            return null;
        }
        return h('div', { className: 'alert ' + (props.kind || 'error') }, props.message);
    }

    function extractErrors(err) {
        var fields = {};
        var general = '';
        Object.keys(err.details || {}).forEach(function (key) {
            if (key === 'form') {
                general = err.details[key];
            } else {
                fields[key] = err.details[key];
            }
        });
        if (!general && !Object.keys(fields).length) {
            general = err.message;
        }
        return { fields: fields, general: general };
    }

    function PasswordHints() {
        return h('ul', { className: 'hints' },
            h('li', null, 'Минимум 8 символов'),
            h('li', null, 'Заглавная и строчная буквы'),
            h('li', null, 'Хотя бы одна цифра'),
            h('li', null, 'Хотя бы один спецсимвол (например, ! @ # $ %)')
        );
    }

    function RegisterForm(props) {
        var name = useState('');
        var email = useState('');
        var password = useState('');
        var confirmation = useState('');
        var honeypot = useState('');
        var busy = useState(false);
        var general = useState('');
        var errors = useState({});

        function submit(event) {
            event.preventDefault();
            busy[1](true);
            general[1]('');
            errors[1]({});

            api('POST', '/api/register', {
                name: name[0],
                email: email[0],
                password: password[0],
                password_confirmation: confirmation[0],
                website: honeypot[0]
            }).then(function (data) {
                csrfToken = data.csrf_token || csrfToken;
                props.onAuthenticated(data.user);
            }).catch(function (err) {
                var parsed = extractErrors(err);
                errors[1](parsed.fields);
                general[1](parsed.general);
            }).then(function () {
                busy[1](false);
            });
        }

        return h('form', { onSubmit: submit, noValidate: true },
            h('h2', null, 'Регистрация'),
            h(Alert, { message: general[0] }),
            h('label', { htmlFor: 'reg-name' }, 'Имя'),
            h('input', {
                id: 'reg-name', type: 'text', autoComplete: 'name', required: true,
                value: name[0], onChange: function (e) { name[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].name }),
            h('label', { htmlFor: 'reg-email' }, 'Email'),
            h('input', {
                id: 'reg-email', type: 'email', autoComplete: 'email', required: true,
                value: email[0], onChange: function (e) { email[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].email }),
            h('label', { htmlFor: 'reg-password' }, 'Пароль'),
            h('input', {
                id: 'reg-password', type: 'password', autoComplete: 'new-password', required: true,
                value: password[0], onChange: function (e) { password[1](e.target.value); }
            }),
            h(PasswordHints),
            h(FieldError, { message: errors[0].password }),
            h('label', { htmlFor: 'reg-confirm' }, 'Повторите пароль'),
            h('input', {
                id: 'reg-confirm', type: 'password', autoComplete: 'new-password', required: true,
                value: confirmation[0], onChange: function (e) { confirmation[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].password_confirmation }),
            // Honeypot: real users never see or fill this field.
            h('div', { className: 'hp-field', 'aria-hidden': 'true' },
                h('label', { htmlFor: 'reg-website' }, 'Website'),
                h('input', {
                    id: 'reg-website', type: 'text', tabIndex: -1, autoComplete: 'off',
                    value: honeypot[0], onChange: function (e) { honeypot[1](e.target.value); }
                })
            ),
            h('button', { type: 'submit', className: 'btn', disabled: busy[0] },
                busy[0] ? 'Отправка…' : 'Зарегистрироваться')
        );
    }

    function LoginForm(props) {
        var email = useState('');
        var password = useState('');
        var busy = useState(false);
        var general = useState('');
        var errors = useState({});

        function submit(event) {
            event.preventDefault();
            busy[1](true);
            general[1]('');
            errors[1]({});

            api('POST', '/api/login', {
                email: email[0],
                password: password[0]
            }).then(function (data) {
                csrfToken = data.csrf_token || csrfToken;
                props.onAuthenticated(data.user);
            }).catch(function (err) {
                var parsed = extractErrors(err);
                errors[1](parsed.fields);
                general[1](parsed.general);
                if (err.code === 'csrf_token_mismatch') {
                    refreshCsrf().catch(function () {});
                }
            }).then(function () {
                busy[1](false);
            });
        }

        return h('form', { onSubmit: submit, noValidate: true },
            h('h2', null, 'Вход'),
            h(Alert, { message: general[0] }),
            h('label', { htmlFor: 'login-email' }, 'Email'),
            h('input', {
                id: 'login-email', type: 'email', autoComplete: 'email', required: true,
                value: email[0], onChange: function (e) { email[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].email }),
            h('label', { htmlFor: 'login-password' }, 'Пароль'),
            h('input', {
                id: 'login-password', type: 'password', autoComplete: 'current-password', required: true,
                value: password[0], onChange: function (e) { password[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].password }),
            h('button', { type: 'submit', className: 'btn', disabled: busy[0] },
                busy[0] ? 'Вход…' : 'Войти')
        );
    }

    function EditProfileForm(props) {
        var user = props.user;
        var name = useState(user.name || '');
        var email = useState(user.email || '');
        var phone = useState(user.phone || '');
        var bio = useState(user.bio || '');
        var busy = useState(false);
        var general = useState('');
        var ok = useState('');
        var errors = useState({});

        function submit(event) {
            event.preventDefault();
            busy[1](true);
            general[1]('');
            ok[1]('');
            errors[1]({});

            api('PATCH', '/api/me', {
                name: name[0],
                email: email[0],
                phone: phone[0],
                bio: bio[0]
            }).then(function (data) {
                props.onUser(data.user);
                ok[1]('Профиль сохранён');
            }).catch(function (err) {
                var parsed = extractErrors(err);
                if (err.code === 'csrf_token_mismatch') {
                    parsed.general = 'Сессия устарела. Обновите страницу и повторите действие.';
                }
                errors[1](parsed.fields);
                general[1](parsed.general);
            }).then(function () {
                busy[1](false);
            });
        }

        return h('form', { onSubmit: submit, noValidate: true },
            h('h2', null, 'Редактировать профиль'),
            h(Alert, { message: general[0] }),
            h(Alert, { message: ok[0], kind: 'ok' }),
            h('label', { htmlFor: 'prof-name' }, 'Имя'),
            h('input', {
                id: 'prof-name', type: 'text', autoComplete: 'name',
                value: name[0], onChange: function (e) { name[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].name }),
            h('label', { htmlFor: 'prof-email' }, 'Email'),
            h('input', {
                id: 'prof-email', type: 'email', autoComplete: 'email',
                value: email[0], onChange: function (e) { email[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].email }),
            h('label', { htmlFor: 'prof-phone' }, 'Телефон'),
            h('input', {
                id: 'prof-phone', type: 'tel', autoComplete: 'tel', placeholder: '+375 29 000-00-00',
                value: phone[0], onChange: function (e) { phone[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].phone }),
            h('label', { htmlFor: 'prof-bio' }, 'О себе'),
            h('textarea', {
                id: 'prof-bio', maxLength: 1000,
                value: bio[0], onChange: function (e) { bio[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].bio }),
            h('button', { type: 'submit', className: 'btn', disabled: busy[0] },
                busy[0] ? 'Сохранение…' : 'Сохранить')
        );
    }

    function ChangePasswordForm() {
        var currentPassword = useState('');
        var newPassword = useState('');
        var confirmation = useState('');
        var busy = useState(false);
        var general = useState('');
        var ok = useState('');
        var errors = useState({});

        function submit(event) {
            event.preventDefault();
            busy[1](true);
            general[1]('');
            ok[1]('');
            errors[1]({});

            api('PATCH', '/api/me/password', {
                current_password: currentPassword[0],
                new_password: newPassword[0],
                new_password_confirmation: confirmation[0]
            }).then(function (data) {
                csrfToken = data.csrf_token || csrfToken;
                ok[1](data.message || 'Пароль успешно изменён');
                currentPassword[1]('');
                newPassword[1]('');
                confirmation[1]('');
            }).catch(function (err) {
                var parsed = extractErrors(err);
                if (err.code === 'csrf_token_mismatch') {
                    parsed.general = 'Сессия устарела. Обновите страницу и повторите действие.';
                }
                errors[1](parsed.fields);
                general[1](parsed.general);
            }).then(function () {
                busy[1](false);
            });
        }

        return h('form', { onSubmit: submit, noValidate: true },
            h('h2', null, 'Сменить пароль'),
            h(Alert, { message: general[0] }),
            h(Alert, { message: ok[0], kind: 'ok' }),
            h('label', { htmlFor: 'pwd-current' }, 'Текущий пароль'),
            h('input', {
                id: 'pwd-current', type: 'password', autoComplete: 'current-password', required: true,
                value: currentPassword[0], onChange: function (e) { currentPassword[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].current_password }),
            h('label', { htmlFor: 'pwd-new' }, 'Новый пароль'),
            h('input', {
                id: 'pwd-new', type: 'password', autoComplete: 'new-password', required: true,
                value: newPassword[0], onChange: function (e) { newPassword[1](e.target.value); }
            }),
            h(PasswordHints),
            h(FieldError, { message: errors[0].new_password }),
            h('label', { htmlFor: 'pwd-confirm' }, 'Повторите новый пароль'),
            h('input', {
                id: 'pwd-confirm', type: 'password', autoComplete: 'new-password', required: true,
                value: confirmation[0], onChange: function (e) { confirmation[1](e.target.value); }
            }),
            h(FieldError, { message: errors[0].new_password_confirmation }),
            h('button', { type: 'submit', className: 'btn', disabled: busy[0] },
                busy[0] ? 'Сохранение…' : 'Изменить пароль')
        );
    }

    function ProfileView(props) {
        var user = props.user;
        var busy = useState(false);

        function logout() {
            busy[1](true);
            api('POST', '/api/logout', {}).then(function () {
                props.onLoggedOut();
            }).catch(function (err) {
                if (err.status === 401) {
                    props.onLoggedOut();
                    return;
                }
                refreshCsrf().catch(function () {}).then(function () {
                    props.onLoggedOut();
                });
            }).then(function () {
                busy[1](false);
            });
        }

        return h('div', null,
            h('div', { className: 'card' },
                h('h2', null, 'Мой профиль'),
                h('dl', { className: 'profile' },
                    h('dt', null, 'ID'), h('dd', null, String(user.id)),
                    h('dt', null, 'Имя'), h('dd', null, user.name),
                    h('dt', null, 'Email'), h('dd', null, user.email),
                    h('dt', null, 'Телефон'), h('dd', null, user.phone || '—'),
                    h('dt', null, 'О себе'), h('dd', null, user.bio || '—'),
                    h('dt', null, 'Создан'), h('dd', null, user.created_at),
                    h('dt', null, 'Обновлён'), h('dd', null, user.updated_at)
                ),
                h('div', { className: 'btn-row' },
                    h('button', {
                        type: 'button', className: 'btn secondary', disabled: busy[0],
                        onClick: logout
                    }, busy[0] ? 'Выход…' : 'Выйти')
                )
            ),
            h('div', { className: 'card' }, h(EditProfileForm, { user: user, onUser: props.onUser })),
            h('div', { className: 'card' }, h(ChangePasswordForm))
        );
    }

    function App() {
        var user = useState(undefined);
        var view = useState('login');
        var bootError = useState('');

        useEffect(function () {
            refreshCsrf().then(function () {
                return api('GET', '/api/me');
            }).then(function (data) {
                user[1](data.user);
            }).catch(function (err) {
                if (err.status === 401) {
                    user[1](null);
                    return;
                }
                bootError[1](err.message);
                user[1](null);
            });
        }, []);

        if (user[0] === undefined) {
            return h('div', { className: 'wrap' },
                h('div', { className: 'card' }, h('p', { className: 'muted' }, 'Загрузка…'))
            );
        }

        var header = h('div', { className: 'card' },
            h('h1', null, 'Askona Test')
        );

        if (user[0]) {
            return h('div', { className: 'wrap' },
                header,
                h(Alert, { message: bootError[0] }),
                h(ProfileView, {
                    user: user[0],
                    onUser: function (updated) { user[1](updated); },
                    onLoggedOut: function () {
                        refreshCsrf().catch(function () {}).then(function () {
                            view[1]('login');
                            user[1](null);
                        });
                    }
                })
            );
        }

        return h('div', { className: 'wrap' },
            header,
            h('div', { className: 'card' },
                h('div', { className: 'tabs' },
                    h('button', {
                        type: 'button', className: view[0] === 'login' ? 'active' : '',
                        onClick: function () { view[1]('login'); }
                    }, 'Вход'),
                    h('button', {
                        type: 'button', className: view[0] === 'register' ? 'active' : '',
                        onClick: function () { view[1]('register'); }
                    }, 'Регистрация')
                ),
                view[0] === 'login'
                    ? h(LoginForm, { onAuthenticated: function (u) { user[1](u); } })
                    : h(RegisterForm, { onAuthenticated: function (u) { user[1](u); } })
            )
        );
    }

    ReactDOM.createRoot(document.getElementById('root')).render(h(App));
})();

/**
 * Shared browser JavaScript for the Project Management site.
 *
 * Plain vanilla JS — no framework, no build step. Server-side PHP still owns
 * all data and permissions; this file only improves the interface.
 */
(function () {
    'use strict';

    function $(selector, root) {
        return (root || document).querySelector(selector);
    }

    function $$(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    /* ---------- light / dark theme ---------- */

    function readTheme() {
        try {
            return localStorage.getItem('pm-theme') === 'dark' ? 'dark' : 'light';
        } catch (error) {
            return 'light';
        }
    }

    function applyTheme(theme) {
        if (theme !== 'dark') {
            theme = 'light';
        }

        document.body.setAttribute('data-theme', theme);

        var label = document.getElementById('theme-label');
        if (label) {
            label.textContent = theme === 'dark' ? 'Dark' : 'Light';
        }

        $$('[data-theme-btn]').forEach(function (button) {
            var active = button.getAttribute('data-theme-btn') === theme;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    function wireThemeSwitch() {
        $$('[data-theme-btn]').forEach(function (button) {
            button.addEventListener('click', function () {
                var theme = button.getAttribute('data-theme-btn') === 'dark' ? 'dark' : 'light';
                try {
                    localStorage.setItem('pm-theme', theme);
                } catch (error) {
                    // Private mode can block storage; the theme still applies.
                }
                applyTheme(theme);
            });
        });
    }

    /* ---------- account dropdown ---------- */

    function wireAvatarMenu() {
        var button = document.getElementById('avatar-btn');
        var menu = document.getElementById('avatar-dropdown');
        if (!button || !menu) {
            return;
        }

        function close() {
            menu.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        }

        button.addEventListener('click', function (event) {
            event.stopPropagation();
            var open = menu.hidden;
            menu.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!menu.hidden && !event.target.closest('.avatar-menu')) {
                close();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !menu.hidden) {
                close();
                button.focus();
            }
        });
    }

    /* ---------- team chat live updates ---------- */

    function wireChatPolling() {
        var feed = document.getElementById('feed');
        if (!feed || !window.fetch || !window.DOMParser) {
            return;
        }

        function nearBottom() {
            return feed.scrollHeight - feed.scrollTop - feed.clientHeight < 80;
        }

        feed.scrollTop = feed.scrollHeight;

        setInterval(function () {
            fetch(window.location.href, { credentials: 'same-origin' })
                .then(function (response) {
                    return response.ok ? response.text() : null;
                })
                .then(function (html) {
                    if (!html) {
                        return;
                    }

                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var next = doc.getElementById('feed');
                    if (!next) {
                        return;
                    }

                    var shouldStick = nearBottom();
                    if (next.innerHTML !== feed.innerHTML) {
                        feed.innerHTML = next.innerHTML;
                        if (shouldStick) {
                            feed.scrollTop = feed.scrollHeight;
                        }
                    }
                })
                .catch(function () {
                    // Keep the current feed if a refresh fails.
                });
        }, 4000);
    }

    /* ---------- confirmation prompts ---------- */

    function wireConfirmForms() {
        $$('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                var message = form.getAttribute('data-confirm') || 'Are you sure?';
                if (!window.confirm(message)) {
                    event.preventDefault();
                }
            });
        });
    }

    /* ---------- client-side validation feedback ---------- */

    function clearFieldError(field) {
        field.removeAttribute('aria-invalid');

        var next = field.nextElementSibling;
        if (next && next.classList.contains('field-error')) {
            next.remove();
        }
    }

    function showFieldError(field, message) {
        var next = field.nextElementSibling;
        if (!next || !next.classList.contains('field-error')) {
            next = document.createElement('p');
            next.className = 'field-error';
            next.setAttribute('role', 'alert');
            field.insertAdjacentElement('afterend', next);
        }

        next.textContent = message;
        field.setAttribute('aria-invalid', 'true');
    }

    function validationMessage(field) {
        if (!field.willValidate || field.validity.valid) {
            return '';
        }
        if (field.validity.valueMissing) {
            return 'This field is required.';
        }
        if (field.validity.typeMismatch) {
            return field.type === 'email' ? 'Enter a valid email address.' : 'Check this value.';
        }
        if (field.validity.tooShort) {
            return 'This value is too short.';
        }
        if (field.validity.tooLong) {
            return 'This value is too long.';
        }
        if (field.validity.rangeUnderflow || field.validity.rangeOverflow) {
            return 'Enter a value within the allowed range.';
        }

        return 'Check this value.';
    }

    function wireFormValidation() {
        $$('form').forEach(function (form) {
            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method !== 'post') {
                return;
            }

            // Let this script show errors instead of browser bubbles.
            form.noValidate = true;

            form.addEventListener('input', function (event) {
                var field = event.target;
                if (field && field.closest) {
                    field = field.closest('input, select, textarea');
                }
                if (field) {
                    clearFieldError(field);
                }
            });

            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                var invalid = [];

                $$('input, select, textarea', form).forEach(function (field) {
                    if (field.disabled || field.type === 'hidden' || !field.willValidate) {
                        return;
                    }

                    clearFieldError(field);
                    var message = validationMessage(field);
                    if (message !== '') {
                        showFieldError(field, message);
                        invalid.push(field);
                    }
                });

                function checkMatch(firstName, secondName) {
                    var first = form.querySelector('input[name="' + firstName + '"]');
                    var second = form.querySelector('input[name="' + secondName + '"]');
                    if (!first || !second || first.value === second.value) {
                        return;
                    }

                    clearFieldError(second);
                    showFieldError(second, 'Passwords do not match.');
                    if (invalid.indexOf(second) === -1) {
                        invalid.push(second);
                    }
                }

                checkMatch('new_password', 'confirm_password');
                checkMatch('password', 'confirm');

                if (invalid.length > 0) {
                    event.preventDefault();
                    invalid[0].focus();
                }
            });
        });
    }

    /* ---------- instant task search ---------- */

    function wireTaskSearch() {
        var form = $('form.task-search');
        var input = form ? $('input[name="q"]', form) : null;
        var tables = $$('table[data-task-table]');

        if (!form || !input || tables.length === 0) {
            return;
        }

        function filterTable(table, query) {
            var body = $('tbody', table);
            if (!body) {
                return;
            }

            var oldEmpty = body.querySelector('tr[data-no-results]');
            if (oldEmpty) {
                oldEmpty.remove();
            }

            var visible = 0;
            var columns = table.querySelectorAll('thead th').length || 1;

            $$('tr', body).forEach(function (row) {
                var haystack = (row.getAttribute('data-search') || '').toLowerCase();
                var matches = query === '' || haystack.indexOf(query) !== -1;
                row.hidden = !matches;
                if (matches) {
                    visible++;
                }
            });

            var group = table.closest('[data-task-group]');
            if (group) {
                group.hidden = visible === 0;
            }

            if (visible === 0 && !group && query !== '') {
                var row = document.createElement('tr');
                row.setAttribute('data-no-results', '');
                var cell = document.createElement('td');
                cell.colSpan = columns;
                cell.className = 'empty';
                cell.textContent = 'No tasks match your search.';
                row.appendChild(cell);
                body.appendChild(row);
            }
        }

        function filterRows() {
            var query = input.value.trim().toLowerCase();
            tables.forEach(function (table) {
                filterTable(table, query);
            });
        }

        input.addEventListener('input', filterRows);
    }

    /* ---------- progress bar animation ---------- */

    function wireProgressAnimation() {
        if (!window.requestAnimationFrame) {
            return;
        }
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        $$('.progress-fill').forEach(function (bar) {
            var target = bar.style.width;
            if (!target) {
                return;
            }

            bar.style.width = '0%';
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    bar.style.width = target;
                });
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(readTheme());
        wireThemeSwitch();
        wireAvatarMenu();
        wireChatPolling();
        wireFormValidation();
        wireConfirmForms();
        wireTaskSearch();
        wireProgressAnimation();
    });
}());

import './chat.js';
import './welcome.js';

/**
 * The registration form asks for different details depending on whether the
 * account is a student or a teacher, so only the relevant panel is shown.
 */
function bindRolePanels() {
    const radios = document.querySelectorAll('[data-role-radio]');
    const panels = document.querySelectorAll('[data-role-panel]');

    if (radios.length === 0 || panels.length === 0) return;

    const apply = (role) => {
        panels.forEach((panel) => {
            const show = panel.dataset.rolePanel === role;
            panel.hidden = !show;

            // A required field inside a hidden panel blocks submit silently
            // ("dead click"), so required follows visibility.
            panel.querySelectorAll('input, select, textarea').forEach((field) => {
                if (show && field.dataset.wasRequired === 'true') {
                    field.setAttribute('required', '');
                } else if (!show) {
                    if (field.hasAttribute('required')) {
                        field.dataset.wasRequired = 'true';
                    }

                    field.removeAttribute('required');
                }
            });
        });
    };

    radios.forEach((radio) => radio.addEventListener('change', () => apply(radio.value)));

    apply(document.querySelector('[data-role-radio]:checked')?.value ?? 'student');
}

bindRolePanels();

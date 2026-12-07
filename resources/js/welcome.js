/**
 * Homepage interactivity: live demo chat, role preview toggle, scroll reveal,
 * expandable feature cards, and a subtle card tilt.
 *
 * Vanilla DOM only — no backend calls. Everything degrades gracefully without
 * JS (static fallback stays in the Blade view) and honours reduced-motion.
 */
const SCRIPTS = {
    student: [
        { from: 'student', text: 'Someone\u2019s been leaving me out at lunch\u2026' },
        { from: 'mito', text: 'Ugh, that hurts to hear. Being left out stings, and it makes complete sense you feel that way. Want to tell me what happened? \u2726' },
        { from: 'student', text: 'Yeah\u2026 they saved seats but not for me' },
        { from: 'mito', text: 'That\u2019s a rubbish feeling \u2014 you deserve a seat too. I\u2019m listening, keep going. \u2726' },
    ],
    teacher: [
        { from: 'mito', text: 'New report filed \u00b7 High risk \u00b7 Sadness \u2726' },
        { from: 'student', text: '\u201cThey call me a loser every day.\u201d \u2014 quoted with the finding' },
        { from: 'mito', text: 'One click opens the full transcript, emotion timeline and suggested next steps.' },
    ],
};

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function bubbleNode(from, text) {
    const isStudent = from === 'student';
    const wrapper = document.createElement('div');
    wrapper.className = isStudent ? 'ml-auto w-fit max-w-[85%] mito-msg' : 'w-fit max-w-[85%] mito-msg';

    const bubble = document.createElement('div');
    bubble.className = isStudent
        ? 'rounded-2xl rounded-br-sm bg-indigo-600 px-4 py-2.5 text-white shadow-md shadow-indigo-600/25'
        : 'rounded-2xl rounded-bl-sm bg-white px-4 py-2.5 text-slate-700 shadow-sm ring-1 ring-slate-200/70';
    bubble.textContent = text;

    wrapper.appendChild(bubble);
    return wrapper;
}

function typingNode() {
    const wrapper = document.createElement('div');
    wrapper.className = 'w-fit max-w-[85%]';
    wrapper.innerHTML = '<div class="flex items-center gap-1.5 rounded-2xl rounded-bl-sm bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200/70"><span class="mito-dots flex gap-1"><i></i><i></i><i></i></span></div>';
    return wrapper;
}

async function typeMitoText(node, full, token) {
    const bubble = node.querySelector('div');
    if (reduceMotion || full.length < 24) {
        bubble.textContent = full;
        return;
    }
    let i = 0;
    bubble.textContent = '\u2726 ';
    while (i < full.length) {
        if (token.cancelled) return;
        i += 3;
        bubble.textContent = full.slice(0, i);
        await sleep(24);
    }
    bubble.textContent = full;
}

function bindDemoChat(root) {
    const stream = root.querySelector('[data-demo-chat]');
    if (!stream) return;

    const roleButtons = [...root.querySelectorAll('[data-demo-role]')];
    const replay = root.querySelector('[data-demo-replay]');
    let role = 'student';
    let runId = 0;

    const setRoleUI = () => {
        roleButtons.forEach((btn) => {
            const active = btn.dataset.demoRole === role;
            btn.dataset.active = String(active);
            btn.setAttribute('aria-pressed', String(active));
        });
    };

    const play = () => {
        const myRun = ++runId;
        const alive = () => myRun === runId;

        stream.innerHTML = '';
        setRoleUI();

        if (reduceMotion) {
            SCRIPTS[role].forEach((line) => stream.appendChild(bubbleNode(line.from, line.text)));
            return;
        }

        (async () => {
            await sleep(500);
            for (const line of SCRIPTS[role]) {
                if (!alive()) return;
                if (line.from === 'mito') {
                    const dots = typingNode();
                    stream.appendChild(dots);
                    await sleep(900);
                    if (!alive()) return;
                    dots.remove();
                    const node = bubbleNode(line.from, '');
                    stream.appendChild(node);
                    await typeMitoText(node, line.text, { get cancelled() { return !alive(); } });
                    await sleep(650);
                } else {
                    await sleep(550);
                    if (!alive()) return;
                    stream.appendChild(bubbleNode(line.from, line.text));
                    await sleep(750);
                }
            }
            await sleep(4200);
            if (alive()) play();
        })();
    };

    const cancelCurrent = () => { runId++; };

    roleButtons.forEach((btn) => btn.addEventListener('click', () => {
        if (btn.dataset.demoRole === role) return;
        role = btn.dataset.demoRole;
        cancelCurrent();
        play();
    }));

    replay?.addEventListener('click', () => {
        cancelCurrent();
        play();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) cancelCurrent();
        else play();
    });

    play();
}

function bindReveal() {
    const targets = document.querySelectorAll('[data-reveal]');
    if (!targets.length) return;

    if (reduceMotion || !('IntersectionObserver' in window)) {
        targets.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });

    targets.forEach((el) => observer.observe(el));
}

function bindFeatureCards() {
    document.querySelectorAll('[data-feature]').forEach((card) => {
        const toggle = () => {
            const open = card.dataset.open === 'true';
            card.dataset.open = String(!open);
            card.setAttribute('aria-expanded', String(!open));
            const more = card.querySelector('[data-feature-more]');
            if (more) more.hidden = open;
            const chevron = card.querySelector('[data-feature-chevron]');
            if (chevron) chevron.style.transform = open ? '' : 'rotate(90deg)';
        };

        card.addEventListener('click', toggle);
        card.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                toggle();
            }
        });
    });
}

function bindTilt() {
    const el = document.querySelector('[data-tilt]');
    if (!el || reduceMotion) return;
    if (!window.matchMedia('(pointer: fine)').matches) return;

    let frame = null;
    el.addEventListener('mousemove', (event) => {
        if (frame) return;
        frame = requestAnimationFrame(() => {
            const rect = el.getBoundingClientRect();
            const x = (event.clientX - rect.left) / rect.width - 0.5;
            const y = (event.clientY - rect.top) / rect.height - 0.5;
            el.style.transform = `perspective(900px) rotateY(${x * 5}deg) rotateX(${-y * 5}deg)`;
            frame = null;
        });
    });
    el.addEventListener('mouseleave', () => {
        el.style.transform = '';
    });
}

const demoRoot = document;
bindDemoChat(demoRoot);
bindReveal();
bindFeatureCards();
bindTilt();

export {};

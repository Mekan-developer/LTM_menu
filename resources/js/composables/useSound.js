import { ref } from 'vue';

// Короткие сигналы без аудиофайлов (Web Audio). Разные звуки для разных событий.
let ctx = null;

// Браузер включает звук только после касания страницы. После перезагрузки ТВ на кухне
// никто не трогает экран — сигнал нового заказа молчал бы, а повар об этом не знал бы.
const blocked = ref(false);

function audio() {
    ctx ??= new (window.AudioContext || window.webkitAudioContext)();
    return ctx;
}

function unlock() {
    try {
        const c = audio();
        if (c.state === 'running') {
            blocked.value = false;
            return;
        }
        c.resume().then(() => {
            blocked.value = c.state !== 'running';
        });
    } catch {
        /* Web Audio недоступен */
    }
}

if (typeof window !== 'undefined') {
    ['pointerdown', 'keydown'].forEach((e) =>
        window.addEventListener(e, unlock, { passive: true }),
    );
}

/** Проверить, разрешён ли звук, не дожидаясь первого сигнала. */
function check() {
    try {
        blocked.value = audio().state !== 'running';
    } catch {
        blocked.value = false;
    }
}

function tone(freq, start, duration, gain = 0.18) {
    const c = audio();
    const osc = c.createOscillator();
    const amp = c.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    amp.gain.setValueAtTime(0, c.currentTime + start);
    amp.gain.linearRampToValueAtTime(gain, c.currentTime + start + 0.01);
    amp.gain.exponentialRampToValueAtTime(
        0.0001,
        c.currentTime + start + duration,
    );
    osc.connect(amp).connect(c.destination);
    osc.start(c.currentTime + start);
    osc.stop(c.currentTime + start + duration + 0.02);
}

export function useSound() {
    return {
        blocked,
        check,
        newOrder: () => {
            try {
                tone(880, 0, 0.18);
                tone(1175, 0.2, 0.22);
            } catch {
                /* звук заблокирован браузером */
            }
        },
        ready: () => {
            try {
                tone(1320, 0, 0.09, 0.14);
            } catch {
                /* */
            }
        },
    };
}

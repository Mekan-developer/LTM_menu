import { onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';

// Охранники открытых сейчас страниц: выход из системы — POST, его не ловит router.on('before').
const guards = new Set();

/**
 * Можно ли уйти: если на странице есть несохранённое — спрашивает подтверждение.
 * Для действий, которые уводят со страницы не GET-переходом (кнопка «Выйти»).
 */
export function confirmLeave() {
    for (const guard of guards) {
        if (guard.isDirty() && !window.confirm(guard.message())) return false;
    }
    return true;
}

/**
 * Не теряем введённое молча: при уходе со страницы с несохранёнными данными спрашиваем подтверждение.
 * Срабатывает на переходы по ссылкам и закрытие вкладки. Отправка самой формы (POST/PUT)
 * и частичные перезагрузки (only) не мешают.
 *
 * @param {() => boolean} isDirty есть ли несохранённое
 * @param {() => string} message текст вопроса
 */
export function useUnsavedGuard(isDirty, message) {
    const beforeUnload = (e) => {
        if (isDirty()) {
            e.preventDefault();
            e.returnValue = '';
        }
    };
    let off = null;
    const guard = { isDirty, message };

    onMounted(() => {
        window.addEventListener('beforeunload', beforeUnload);
        guards.add(guard);
        off = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (visit.method !== 'get' || visit.only?.length > 0) return;
            if (isDirty() && !window.confirm(message())) event.preventDefault();
        });
    });
    onUnmounted(() => {
        window.removeEventListener('beforeunload', beforeUnload);
        guards.delete(guard);
        off?.();
    });
}

// Уведомления сотрудника: одна лента на всю вкладку, чтобы при переходах счётчики не мигали.
import { reactive, ref } from 'vue';
import axios from 'axios';

const state = reactive({
    userId: null,
    loaded: false,
    unread: 0,
    sections: {},
    items: [],
});
// Последнее только что пришедшее уведомление — для всплывающей карточки и звука.
const arrived = ref(null);
let known = new Set();

function apply(feed) {
    // При первой загрузке всё «новое» уже лежало — не шумим.
    const fresh = state.loaded
        ? feed.items.find((item) => !item.read && !known.has(item.id))
        : null;
    feed.items.forEach((item) => known.add(item.id));
    Object.assign(state, {
        loaded: true,
        unread: feed.unread,
        sections: feed.sections,
        items: feed.items,
    });
    if (fresh) arrived.value = fresh;
}

async function request(send) {
    const userId = state.userId;
    try {
        const { data } = await send();
        // Пока ждали ответ, на общем планшете мог войти другой сотрудник.
        if (userId === state.userId) apply(data);
    } catch {
        /* нет связи или закончилась сессия — повторим при следующем опросе */
    }
}

const refresh = () => request(() => axios.get(route('notifications.index')));
// payload: { id } | { section } | { all: true }
const markRead = (payload) =>
    request(() => axios.post(route('notifications.read'), payload));

export function useNotifications(userId) {
    if (state.userId !== userId) {
        known = new Set();
        arrived.value = null;
        Object.assign(state, {
            userId,
            loaded: false,
            unread: 0,
            sections: {},
            items: [],
        });
    }

    return { state, arrived, refresh, markRead };
}

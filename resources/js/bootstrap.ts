/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

import axios from "axios";
window.axios = axios;

window.axios.defaults.headers.common["X-Requested-With"] = "XMLHttpRequest";

/**
 * 419: the page was open longer than the session, so its CSRF token is old, and
 * the server did nothing with the request. With "Remember me" the user is still
 * signed in: get a new token (any page sets the cookie) and send the request one
 * more time. Without it, the server answers the second request with the login page.
 */
window.axios.interceptors.response.use(undefined, async (error) => {
  const request = error.config;
  if (error.response?.status !== 419 || !request || request.sentAgain)
    throw error;
  await window.axios.get(route("privacyPolicy"));
  return window.axios.request({ ...request, sentAgain: true });
});

//prevent increasing/decreasing an input element of type number by mouse wheel
document.addEventListener("wheel", function (event) {
  if (
    (document.activeElement as HTMLInputElement)?.type &&
    (document.activeElement as HTMLInputElement).type === "number"
  ) {
    (document.activeElement as HTMLInputElement).blur();
  }
});
/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allows your team to easily build robust real-time web applications.
 */

// import Echo from 'laravel-echo';

// import Pusher from 'pusher-js';
// window.Pusher = Pusher;

// window.Echo = new Echo({
//     broadcaster: 'pusher',
//     key: import.meta.env.VITE_PUSHER_APP_KEY,
//     cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1',
//     wsHost: import.meta.env.VITE_PUSHER_HOST ? import.meta.env.VITE_PUSHER_HOST : `ws-${import.meta.env.VITE_PUSHER_APP_CLUSTER}.pusher.com`,
//     wsPort: import.meta.env.VITE_PUSHER_PORT ?? 80,
//     wssPort: import.meta.env.VITE_PUSHER_PORT ?? 443,
//     forceTLS: (import.meta.env.VITE_PUSHER_SCHEME ?? 'https') === 'https',
//     enabledTransports: ['ws', 'wss'],
// });

import axios from "axios";

/**
 * The sign-in had ended, and the assets changed (a new version of the app): Inertia loads
 * the login page with a full page load, and `onSuccess` of the request does not run. This
 * calls `callback` before it.
 *
 * @returns stop listening
 */
export default function onLoginReload(callback: () => void): () => void {
  const id = axios.interceptors.response.use(undefined, (error) => {
    const location = error.response?.headers["x-inertia-location"];
    if (
      location &&
      new URL(location, window.location.href).pathname ===
        new URL(route("login"), window.location.href).pathname
    )
      callback();
    throw error;
  });
  return () => axios.interceptors.response.eject(id);
}

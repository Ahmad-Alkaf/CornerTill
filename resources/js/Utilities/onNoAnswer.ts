import { router } from "@inertiajs/react";
import axios from "axios";
import onLoginReload from "./onLoginReload";

/**
 * For a request of Inertia that saves something in a window that stays open.
 *
 * @param notConfirmed there was no answer (for example the connection was lost), or an error
 * page of a proxy: the server can have saved it
 * @param notSignedIn the sign-in had ended: nothing was saved, and the login page opens
 * @returns stop listening
 */
export default function onNoAnswer(
  notConfirmed: () => void,
  notSignedIn: () => void,
): () => void {
  const listeners = [
    onLoginReload(notSignedIn),
    router.on("exception", ({ detail: { exception } }) => {
      if (axios.isAxiosError(exception) && !exception.response) notConfirmed();
    }),
    router.on("invalid", (event) => {
      if (event.detail.response.status < 500) return;
      event.preventDefault();
      notConfirmed();
    }),
  ];
  return () => listeners.forEach((stop) => stop());
}

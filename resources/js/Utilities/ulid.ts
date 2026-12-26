const letters = "0123456789abcdefghjkmnpqrstvwxyz";

/**
 * A new ULID, the same format as the IDs of the server: 10 characters of time
 * and 16 random characters.
 */
export default function ulid(): string {
  let time = Date.now();
  let id = "";
  for (let i = 0; i < 10; i++) {
    id = letters[time % 32] + id;
    time = Math.floor(time / 32);
  }
  for (const byte of crypto.getRandomValues(new Uint8Array(16)))
    id += letters[byte % 32];
  return id;
}

import crypto from "crypto";

const decode = (part) => JSON.parse(Buffer.from(part, "base64url").toString("utf8"));

// Returns the user id inside a login token from the API, or null if the token is not valid
export function userIdFromToken(token, secret) {
  if (typeof token !== "string" || !secret) return null;

  const parts = token.replace(/^Bearer\s+/i, "").split(".");
  if (parts.length !== 3) return null;

  try {
    const [header, payload, signature] = parts;

    // The API signs with HS256. Refusing anything else blocks tokens that ask for no signature.
    if (decode(header).alg !== "HS256") return null;

    const expected = crypto
      .createHmac("sha256", secret)
      .update(`${header}.${payload}`)
      .digest();
    const received = Buffer.from(signature, "base64url");

    if (
      received.length !== expected.length ||
      !crypto.timingSafeEqual(received, expected)
    ) {
      return null;
    }

    const { sub, exp } = decode(payload);
    if (!sub || !exp || exp * 1000 <= Date.now()) return null;

    return String(sub);
  } catch {
    return null;
  }
}

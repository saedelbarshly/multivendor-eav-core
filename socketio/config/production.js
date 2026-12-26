import "dotenv/config";

export default {
  server: {
    port: process.env.SOCKET_PORT,
    cert: process.env.SSL_CERT_PATH,
    key: process.env.SSL_KEY_PATH,
    host: process.env.SERVER_HOST,
  },
  jwtSecret: process.env.JWT_SECRET,
  redis: {
    host: process.env.REDIS_HOST || "127.0.0.1",
    port: process.env.REDIS_PORT || 6379,
    // Laravel's .env writes "null" for no password
    password:
      process.env.REDIS_PASSWORD && process.env.REDIS_PASSWORD !== "null"
        ? process.env.REDIS_PASSWORD
        : undefined,
  },
};

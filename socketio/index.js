import express from "express";
import fs from "fs";
import http from "http";
import https from "https";
import { Server } from "socket.io";
import redis from "redis";
import productionData from "./config/production.js";
import { userIdFromToken } from "./auth.js";

const app = express();

const cert = productionData.server.cert;
const key = productionData.server.key;

// Without a certificate the server speaks plain HTTP, for use behind nginx
const useTls = Boolean(cert && key);

const server = useTls
  ? https.createServer(
      { cert: fs.readFileSync(cert), key: fs.readFileSync(key) },
      app
    )
  : http.createServer(app);

const io = new Server(server, {
  cors: {
    methods: ["GET", "PATCH", "POST", "PUT"],
    origin: true,
    credentials: true,
    transports: ["websocket", "polling"],
  },
});

const redisClient = redis.createClient(productionData.redis);
const redisPublisher = redis.createClient(productionData.redis);

redisClient.on("error", (err) => console.error("[Redis] error:", err));
redisPublisher.on("error", (err) => console.error("[Redis] pub error:", err));

redisClient.subscribe("socket-channel");

if (!productionData.jwtSecret) {
  console.warn("JWT_SECRET is missing, so nobody will receive live notifications");
}

io.on("connection", (socket) => {
  // A user gets live notifications only with the login token from the API:
  // io(url, { auth: { token } })
  const userId = userIdFromToken(
    socket.handshake.auth?.token || socket.handshake.headers.authorization,
    productionData.jwtSecret
  );
  if (userId) socket.join(`user-${userId}`);

  socket.on("join-order-room", (data) => {
    if (typeof data === "string") data = JSON.parse(data);
    const room = `order-${data.orderId}`;
    socket.join(room);
    console.log(`Socket ${socket.id} joined ${room}`);
  });

  socket.on("leave-order-room", (data) => {
    if (typeof data === "string") data = JSON.parse(data);
    const room = `order-${data.orderId}`;
    socket.leave(room);
    console.log(`Socket ${socket.id} left ${room}`);
  });

  socket.on("order-location-update", (data) => {
    if (typeof data === "string") data = JSON.parse(data);

    const { orderId, lat, lng } = data;
    const room = `order-${orderId}`;

    io.to(room).emit("order-location", data);

    const payload = {
      event: "order-location-update",
      data: { orderId, lat, lng },
    };

    redisPublisher.publish("multivendor-eav-core-node-publisher", JSON.stringify(payload));
  });

  socket.on("typing", (data) => {
    if (typeof data === "string") data = JSON.parse(data);

    const { orderId, user_type, typing } = data;
    const room = `order-${orderId}`;

    io.to(room).emit("typing", { user_type, typing });
  });

  socket.on("message-read", (data) => {
    if (typeof data === "string") data = JSON.parse(data);

    const { orderId } = data;
    const room = `order-${orderId}`;

    io.to(room).emit("message-read", data);
  });

  socket.on("disconnect", () => {
    console.log("Client disconnected");
  });
});

redisClient.on("message", (channel, message) => {
  try {
    const { event, data = {}, room } = JSON.parse(message);

    if (!event) {
      console.warn("Redis payload missing event:", message);
      return;
    }

    if (room && typeof room === "string" && room.trim()) {
      io.to(room).emit(event, data);
      console.log(`Received ${event} (room: ${room})`);
      return;
    }

    io.emit(event, data);
    console.log(`Received ${event} (global)`);
  } catch (err) {
    console.error("[Redis] Invalid message:", message, err);
  }
});

const host = productionData.server.host;
const port = productionData.server.port;

server.listen(port, host, () => {
  console.log(`Server running at ${useTls ? "https" : "http"}://${host}:${port}`);
});

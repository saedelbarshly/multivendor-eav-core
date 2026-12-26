FROM node:24-alpine

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund

COPY socketio ./socketio

ENV NODE_ENV=production SERVER_HOST=0.0.0.0 SOCKET_PORT=4032
EXPOSE 4032

USER node
CMD ["node", "socketio/index.js"]

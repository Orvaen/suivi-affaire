# Version web de Suivi affaire, servie par le serveur de production d'Expo.
#
#   docker compose up -d --build      puis ouvrir http://<serveur>:8080
#
# L'application Android n'est pas concernée : elle se construit avec EAS (voir README).

# --- Étape 1 : installation des dépendances et export du site web ---
FROM node:24-slim AS build
WORKDIR /app

ENV EXPO_NO_TELEMETRY=1

# Les dépendances d'abord : cette couche reste en cache tant que package-lock.json ne change pas.
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npx expo export --platform web

# On ne garde que les dépendances utiles à l'exécution.
RUN npm prune --omit=dev

# --- Étape 2 : image finale, sans le code source ni les outils de build ---
FROM node:24-slim
WORKDIR /app

ENV NODE_ENV=production \
    EXPO_NO_TELEMETRY=1 \
    PORT=8080

COPY --from=build --chown=node:node /app/package.json /app/app.json ./
COPY --from=build --chown=node:node /app/node_modules ./node_modules
COPY --from=build --chown=node:node /app/dist ./dist

# Le serveur tourne avec un utilisateur sans droits d'administration.
USER node
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD node -e "fetch('http://127.0.0.1:' + process.env.PORT).then((r) => process.exit(r.ok ? 0 : 1)).catch(() => process.exit(1))"

CMD ["sh", "-c", "exec npx expo serve --port $PORT"]

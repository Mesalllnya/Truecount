# TrueCount NEAR Anchor Sidecar (Issue #79)
# HTTP kecil yang memegang kunci privat NEAR untuk menerbitkan / membaca
# Merkle root hasil seal di NEAR testnet. Dijalankan sebagai service
# "sidecar" di docker-compose.yml — backend PHP memanggilnya lewat
# network Compose (http://sidecar:8787).
#
# Kunci privat TIDAK dibakar ke image — masuk lewat env_file
# sidecar/.env (lihat docker-compose.yml).

FROM node:22-alpine

WORKDIR /app

# Dependency dulu (cache layer)
COPY package.json package-lock.json ./
RUN npm ci --omit=dev

# Hanya src/ yang dibutuhkan runtime (deploy.js & contract/ dipakai dari host)
COPY src ./src

EXPOSE 8787

CMD ["node", "src/server.js"]

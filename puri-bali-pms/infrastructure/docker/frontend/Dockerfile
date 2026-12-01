FROM node:22-alpine

WORKDIR /app

COPY infrastructure/docker/frontend/entrypoint.sh /usr/local/bin/pms-fe-entrypoint.sh
RUN chmod +x /usr/local/bin/pms-fe-entrypoint.sh

COPY frontend/package.json ./
RUN npm install --no-audit --no-fund

COPY frontend/ ./

EXPOSE 5173
ENTRYPOINT ["/usr/local/bin/pms-fe-entrypoint.sh"]
CMD ["npm", "run", "dev"]

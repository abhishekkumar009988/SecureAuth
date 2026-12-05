FROM node:24-alpine AS build
WORKDIR /app/frontend
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
COPY docs/openapi.json /app/docs/openapi.json
RUN npm run build
FROM nginx:stable-alpine
COPY --from=build /app/frontend/dist /usr/share/nginx/html

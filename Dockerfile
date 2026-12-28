# One-image demo: PHP 8.3 + Composer + Node 20, builds the workspace app and
# serves backend (:8000) and frontend preview (:5173).
FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends \
      git unzip libsqlite3-dev curl ca-certificates \
    && docker-php-ext-install pdo_sqlite opcache \
    && curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . /app
RUN bash setup.sh && (cd workspace/frontend && npm run build)
EXPOSE 8000 5173
CMD ["bash", "-c", "(cd build/backend && php artisan serve --host=0.0.0.0 --port=8000) & (cd workspace/frontend && npm run preview -- --host 0.0.0.0) & wait"]

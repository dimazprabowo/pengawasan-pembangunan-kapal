# PHP 8.5 FPM on Alpine + nginx, both kept running by supervisord in one container.
# nginx listens on :8000 and serves public/ itself; PHP goes to php-fpm on
# 127.0.0.1:9000. The same image runs queue/reverb/scheduler with a compose
# `command:` override (then only that artisan process runs, no nginx/fpm).
FROM php:8.5-fpm-alpine

# Runtime packages:
# - nginx + supervisor: the web server and the process manager for nginx + fpm.
# - git, node/npm, zip/unzip: the deploy builds inside the container
#   (composer install, npm run build).
# - poppler-utils: pdfinfo/pdftoppm/pdftotext/pdfseparate/pdfunite for
#   PdfPageService + PdfPengesahanService (render & merge PDF).
# - libreoffice-writer: headless soffice for DocxToPdfService (DOCX -> PDF for
#   report attachments and Release PDF; Word COM only exists on Windows).
# - fonts: Liberation (metric-compatible Arial/Times) + DejaVu for the
#   LibreOffice conversion.
# - icu-data-full: non-English locales (id_ID); the default icu-data-en only
#   knows English.
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    git \
    zip \
    unzip \
    nodejs \
    npm \
    ca-certificates \
    poppler-utils \
    libreoffice-writer \
    fontconfig \
    font-dejavu \
    font-liberation \
    icu-data-full \
    && fc-cache -f

# install-php-extensions pulls each extension's build deps, compiles, keeps only
# the runtime libraries and cleans up. mbstring, pdo_sqlite and opcache already
# ship with the official image (opcache is built into the PHP 8.5 engine).
# - gd: Intervention Image (jpeg, webp, freetype; WebP is required for uploads).
# - intl: Illuminate\Support\Number (`php artisan db:show` needs it).
# - pcntl: signal handling for reverb:start and queue:work (job timeouts).
# - excimer: Sentry profiling.
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    pdo_pgsql \
    zip \
    bcmath \
    exif \
    pcntl \
    sockets \
    intl \
    gd \
    redis \
    excimer

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

ENV SOFFICE_BINARY=/usr/bin/soffice \
    SAL_USE_VCLPLUGIN=svp

WORKDIR /var/www/html

# local.ini for development, prod.ini on staging/production (build arg in compose).
ARG PHP_INI=local.ini
COPY ${PHP_INI} /usr/local/etc/php/conf.d/zz-app.ini
COPY php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-pool.conf
COPY nginx.conf /etc/nginx/http.d/default.conf
COPY supervisord.conf /etc/supervisord.conf

# php-fpm and nginx workers run as `app` (uid 1000), so files PHP writes into the
# bind-mounted storage/ stay owned by the deploy user. The container itself
# stays root: deploy steps (`docker exec ... chown`, composer) rely on that.
# nginx buffers request bodies (uploads) under /var/lib/nginx/tmp: `app` must own it.
RUN addgroup -g 1000 app && \
    adduser -D -u 1000 -G app app && \
    sed -i 's/^user nginx;/user app;/' /etc/nginx/nginx.conf && \
    mkdir -p /var/lib/nginx/tmp /run/nginx && \
    chown -R app:app /var/www/html /var/lib/nginx /var/log/nginx /run/nginx

# Allow git to run inside the container
RUN git config --global --add safe.directory /var/www/html

# Smoke test: soffice converts as the `app` user and poppler reads the result.
RUN set -eu; \
    test -x "$SOFFICE_BINARY"; \
    su -s /bin/sh app -c ' \
        set -eu; work="$(mktemp -d)"; \
        printf "%s\n" "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Liberation Sans;}}\\f0\\fs20 SIMPRO PDF conversion check}" > "$work/smoke.rtf"; \
        "$SOFFICE_BINARY" "-env:UserInstallation=file://$work/profile" --headless --norestore \
            --convert-to pdf:writer_pdf_Export --outdir "$work" "$work/smoke.rtf" > /dev/null; \
        test -s "$work/smoke.pdf"; pdfinfo "$work/smoke.pdf" > /dev/null; rm -rf "$work"'

EXPOSE 8000

# Services reusing this image for artisan commands (queue, reverb, scheduler)
# disable this healthcheck in compose.
HEALTHCHECK --interval=30s --timeout=15s --start-period=30s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up > /dev/null || exit 1

CMD ["supervisord", "-c", "/etc/supervisord.conf"]

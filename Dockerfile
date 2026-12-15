FROM composer:2 AS composer

FROM alpine:3.22

RUN apk add --no-cache \
        apache2 \
        curl \
        gzip \
        mariadb-client \
        openssl \
        tzdata \
        php84 \
        php84-apache2 \
        php84-bcmath \
        php84-ctype \
        php84-curl \
        php84-dom \
        php84-exif \
        php84-fileinfo \
        php84-gd \
        php84-iconv \
        php84-intl \
        php84-mbstring \
        php84-mysqli \
        php84-mysqlnd \
        php84-opcache \
        php84-openssl \
        php84-pdo \
        php84-pdo_mysql \
        php84-phar \
        php84-session \
        php84-simplexml \
        php84-sodium \
        php84-tokenizer \
        php84-xml \
        php84-xmlreader \
        php84-xmlwriter \
        php84-zip \
    && ln -sf /usr/bin/php84 /usr/bin/php \
    && mkdir -p /var/www/html /run/apache2 /var/www/html/uploads /var/www/html/backups /var/www/html/docker \
    && sed -i 's#^DocumentRoot ".*"#DocumentRoot "/var/www/html"#' /etc/apache2/httpd.conf \
    && sed -i 's#^<Directory "/var/www/localhost/htdocs">#<Directory "/var/www/html">#' /etc/apache2/httpd.conf \
    && sed -i 's#AllowOverride None#AllowOverride All#' /etc/apache2/httpd.conf \
    && sed -i 's#DirectoryIndex index.html#DirectoryIndex index.php index.html#' /etc/apache2/httpd.conf \
    && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/httpd.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        '<Directory "/var/www/html/uploads">' \
        '    AllowOverride None' \
        '    Options -Indexes -ExecCGI' \
        '    <FilesMatch "\.(php[0-9]?|phtml|phar)$">' \
        '        Require all denied' \
        '    </FilesMatch>' \
        '    <IfModule php_module>' \
        '        php_admin_flag engine off' \
        '    </IfModule>' \
        '</Directory>' \
        > /etc/apache2/conf.d/sms.conf \
    && chown -R apache:apache /var/www/html /run/apache2 /var/log/apache2

COPY docker/php.ini /etc/php84/conf.d/99-sms.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /var/www/html

# Explicit paths (destination includes dir name) — avoids COPY . . and flattened dirs.
COPY --chown=apache:apache packages/ ./packages/
COPY --chown=apache:apache ajax/ ./ajax/
COPY --chown=apache:apache components/ ./components/
COPY --chown=apache:apache controller/ ./controller/
COPY --chown=apache:apache css/ ./css/
COPY --chown=apache:apache img/ ./img/
COPY --chown=apache:apache includes/ ./includes/
COPY --chown=apache:apache js/ ./js/
COPY --chown=apache:apache model/ ./model/
COPY --chown=apache:apache resources/ ./resources/
COPY --chown=apache:apache services/ ./services/
COPY --chown=apache:apache webhooks/ ./webhooks/
COPY --chown=apache:apache uploads/ ./uploads/
COPY --chown=apache:apache docker/cron.sh ./docker/cron.sh
COPY --chown=apache:apache docker/migrate.php ./docker/migrate.php
COPY --chown=apache:apache docker/cli-backup.php ./docker/cli-backup.php
COPY --chown=apache:apache docker/cli-restore.php ./docker/cli-restore.php
COPY --chown=apache:apache \
    *.php .htaccess composer.json composer.lock logo.png favicon.ico \
    Contacts.xlsx Example.xlsx Example-MMS.xlsx \
    ./

# Install PHP dependencies inside the image (vendor/ is not committed).
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader \
    && rm -f /usr/local/bin/composer \
    && rm -rf /root/.composer /tmp/*

# Config is generated at runtime from environment variables.
RUN rm -f config.php \
    && mkdir -p uploads backups \
    && chown -R apache:apache /var/www/html

USER apache

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["httpd", "-D", "FOREGROUND"]

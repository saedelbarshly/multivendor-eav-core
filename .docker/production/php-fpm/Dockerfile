FROM common-php AS vendor

ENV COMPOSER_ALLOW_SUPERUSER=1

# Dependencies first, so a code change does not reinstall them
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader \
        --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction


FROM common-php AS production

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY .docker/production/php-fpm/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY .docker/production/php-fpm/pool.conf /usr/local/etc/php-fpm.d/zzz-app.conf
ENV PHP_FPM_MAX_CHILDREN=10

COPY --from=vendor /var/www /var/www
COPY .docker/production/php-fpm/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache

# artisan tinker writes its history under HOME
ENV HOME=/tmp

USER www-data
ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]

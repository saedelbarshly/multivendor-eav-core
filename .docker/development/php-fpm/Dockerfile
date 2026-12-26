FROM common-php AS development

ARG XDEBUG_ENABLED=true
ARG XDEBUG_MODE=develop,debug
ARG XDEBUG_HOST=host.docker.internal
# Match your own user on Linux so files created in the project stay yours
ARG UID=1000
ARG GID=1000

RUN if [ "$XDEBUG_ENABLED" = "true" ]; then \
    pecl install xdebug && \
    docker-php-ext-enable xdebug && \
    echo "xdebug.mode=$XDEBUG_MODE" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.client_host=$XDEBUG_HOST" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.log_level=0" >> /usr/local/etc/php/conf.d/xdebug.ini ; \
fi

RUN groupmod -o -g "$GID" www-data \
    && usermod -o -u "$UID" -g "$GID" -d /home/www-data www-data \
    && mkdir -p /home/www-data /var/www/vendor \
    && chown -R www-data:www-data /home/www-data /var/www
ENV HOME=/home/www-data

COPY .docker/development/php-fpm/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

USER www-data
ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]

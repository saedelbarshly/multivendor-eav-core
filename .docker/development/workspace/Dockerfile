ARG NODE_VERSION=24
FROM node:${NODE_VERSION}-slim AS node

# Same PHP and extensions as the app, so composer and artisan behave the same
FROM common-php AS workspace

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "$GID" www-data \
    && usermod -o -u "$UID" -g "$GID" -d /home/www-data www-data \
    && mkdir -p /home/www-data /var/www/vendor /var/www/node_modules \
    && chown -R www-data:www-data /home/www-data /var/www
ENV HOME=/home/www-data

USER www-data
CMD ["bash"]

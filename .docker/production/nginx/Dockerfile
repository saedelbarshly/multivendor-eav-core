FROM nginx:stable-alpine

COPY .docker/production/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/public

WORKDIR /var/www

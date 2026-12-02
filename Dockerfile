FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite
WORKDIR /opt/rshelpdesk
COPY app ./app
COPY bin ./bin
COPY database ./database
COPY public ./public
COPY deploy ./deploy
COPY VERSION.txt ./VERSION.txt
RUN cp deploy/php.ini /usr/local/etc/php/conf.d/rshelpdesk.ini \
    && chmod +x deploy/start.sh \
    && chown -R root:root /opt/rshelpdesk
ENV APP_ENV=production
EXPOSE 80
CMD ["/opt/rshelpdesk/deploy/start.sh"]

# ============================================================
# 起名网站系统 · 生产镜像（Apache + PHP-FPM 模块 + pdo_mysql）
# 构建：docker build -t qiming .
# 启动：docker compose up -d
# ============================================================
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers expires \
 && rm -f /etc/apache2/sites-enabled/000-default.conf

COPY deploy/apache-qiming.conf /etc/apache2/sites-available/qiming.conf
COPY deploy/apache-security.conf /etc/apache2/conf-available/qiming-security.conf
RUN a2enconf qiming-security && a2ensite qiming

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html/storage \
 && chmod 775 /var/www/html/storage \
 && chmod +x /var/www/html/deploy/docker-entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
  CMD curl -fsS http://127.0.0.1/ >/dev/null || exit 1

ENTRYPOINT ["/var/www/html/deploy/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

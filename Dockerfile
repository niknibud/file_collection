FROM php:8.2-apache

# Устанавливаем зависимости для компиляции расширений
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libonig-dev \
    libfreetype6-dev \
    default-libmysqlclient-dev \
    && rm -rf /var/lib/apt/lists/*

# Устанавливаем расширения
RUN docker-php-ext-install pdo_mysql mbstring

# Включаем подхват переменных окружения
RUN echo 'variables_order = "EGPCS"' > /usr/local/etc/php/conf.d/docker-vars.ini

# Включаем mod_rewrite
RUN a2enmod rewrite

# Настраиваем Apache
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Копируем приложение
COPY --chown=www-data:www-data . /var/www/html

# Создаём директорию uploads и даём права
RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

# Открываем порт
EXPOSE 80

CMD ["apache2-foreground"]

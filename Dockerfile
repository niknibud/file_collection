FROM php:8.2-apache

# Composer только для разработки/тестов (на хостинг не загружается)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Устанавливаем зависимости для сборки расширений
RUN apt-get update && apt-get install -y --no-install-recommends \
    default-libmysqlclient-dev \
    unzip \
    git \
    && rm -rf /var/lib/apt/lists/*

# Устанавливаем расширения (fileinfo входит в PHP 8.2 по умолчанию)
RUN docker-php-ext-install pdo_mysql opcache && docker-php-ext-enable opcache

# pcov — драйвер покрытия для тестов и мутационного анализа (P6.4).
# Инструментируется только src/, чтобы не тратить память на vendor/.
RUN pecl install pcov && docker-php-ext-enable pcov \
    && { echo 'pcov.enabled=1'; echo 'pcov.directory=/var/www/html/src'; } > /usr/local/etc/php/conf.d/pcov.ini

# Настройки PHP: лимиты загрузки, скрытие ошибок, логирование в stderr
RUN { \
        echo 'upload_max_filesize=100M'; \
        echo 'post_max_size=105M'; \
        echo 'memory_limit=256M'; \
        echo 'max_execution_time=60'; \
        echo 'display_errors=Off'; \
        echo 'log_errors=On'; \
        echo 'error_log=/dev/stderr'; \
        echo 'date.timezone=Europe/Moscow'; \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=1'; \
        echo 'opcache.revalidate_freq=0'; \
    } > /usr/local/etc/php/conf.d/app.ini

# Настраиваем Apache
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Копируем приложение
COPY --chown=www-data:www-data . /var/www/html

# Директория загруженных файлов (монтируется отдельным именованным volume)
RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

# Каталог логов приложения (P4, задача 4.4) должен быть доступен на запись www-data
RUN mkdir -p /var/www/html/logs && chown -R www-data:www-data /var/www/html/logs

EXPOSE 80

# Перед запуском Apache применяем неприменённые миграции схемы БД
CMD ["sh", "-c", "php /var/www/html/bin/migrate.php && exec apache2-foreground"]

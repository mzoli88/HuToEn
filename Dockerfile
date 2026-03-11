FROM php:8.3-apache
#docker-compose up --build
# Install bcmath and ensure libcurl is present
RUN apt-get update \
    && apt-get install -y libcurl4-openssl-dev \
    && docker-php-ext-install bcmath \
    && rm -rf /var/lib/apt/lists/*

# Copy custom Apache vhost (sets DocumentRoot to /var/www/html/public)
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Enable mod_rewrite
RUN a2enmod rewrite

WORKDIR /var/www/html

# Copy application source
COPY src/ ./src/
COPY public/ ./public/

EXPOSE 80

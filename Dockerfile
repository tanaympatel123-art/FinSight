FROM dunglas/frankenphp:latest

# Install PHP extensions required for FinSight (PDO MySQL)
RUN install-php-extensions pdo_mysql

# Set working directory
WORKDIR /app

# Copy application files to container
COPY . /app

# Copy Caddyfile configuration
COPY Caddyfile /etc/caddy/Caddyfile

# Expose default HTTP port
EXPOSE 80

# Run FrankenPHP server
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

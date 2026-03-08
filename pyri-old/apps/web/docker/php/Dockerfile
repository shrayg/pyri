FROM php:8.0.9-apache

# Set environment variables for better build performance
ENV DEBIAN_FRONTEND=noninteractive
ENV APT_KEY_DONT_WARN_ON_DANGEROUS_USAGE=1

# Accept build arguments for user/group IDs
ARG USER_ID=1000
ARG GROUP_ID=1000

# Install core system dependencies first
RUN apt-get update && apt-get upgrade -y && \
    apt-get install -y --no-install-recommends \
        # Core utilities
        curl \
        wget \
        gnupg \
        git \
        unzip \
        ca-certificates \
        # PHP dependencies
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        # Book parsing dependencies
        poppler-utils \
        libzip-dev \
        # MySQL client for database connectivity checks
        default-mysql-client && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install ImageMagick dependencies separately
RUN apt-get update && \
    apt-get install -y --no-install-recommends \
        imagemagick \
        libmagickwand-dev && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install Java separately
RUN apt-get update && \
    apt-get install -y --no-install-recommends \
        default-jdk && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install cron separately to ensure it's not skipped
RUN apt-get update && \
    apt-get install -y --no-install-recommends cron && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install spell checking dependencies separately to ensure they're not skipped
RUN apt-get update && \
    apt-get install -y --no-install-recommends aspell && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install Node.js 20.x LTS
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - && \
    apt-get update && \
    apt-get install -y nodejs --no-install-recommends && \
    npm install -g npm@latest && \
    rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Enable Apache modules (including HTTP/2)
RUN a2enmod rewrite ssl headers substitute http2

# Configure PHP extensions with optimized settings
RUN docker-php-ext-configure gd --with-freetype --with-jpeg && \
    docker-php-ext-install -j$(nproc) gd pdo pdo_mysql mysqli opcache zip

# Install Imagick and Xdebug extensions via PECL
RUN pecl install imagick xdebug && \
    echo "extension=imagick.so" > /usr/local/etc/php/conf.d/imagick.ini && \
    docker-php-ext-enable imagick

# Copy Xdebug configuration
COPY xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

# Configure ImageMagick policy to allow PDF operations
RUN sed -i 's|rights="none" pattern="PDF"|rights="read\|write" pattern="PDF"|' /etc/ImageMagick-6/policy.xml

# Install MCP servers and tools
RUN npm install -g \
    mysql-mcp-server \
    @anthropic-ai/claude-code \
    @modelcontextprotocol/server-filesystem@latest \
    @mcp-get-community/server-curl \
    @modelcontextprotocol/server-github@latest \
    @roychri/mcp-server-asana \
    @google/gemini-cli \
    @openapitools/openapi-generator-cli && \
    npm cache clean --force

# Install Chromium (works on both amd64 and arm64)
RUN apt-get update && apt-get install -y \
    chromium \
    chromium-driver \
    && rm -rf /var/lib/apt/lists/*

# Set Chromium path for any tools that need it
ENV CHROME_BIN=/usr/bin/chromium
ENV CHROMEDRIVER_PATH=/usr/bin/chromedriver

# Configure Apache for better performance and HTTP/2
RUN echo "ServerTokens Prod" >> /etc/apache2/conf-available/security.conf && \
    echo "ServerSignature Off" >> /etc/apache2/conf-available/security.conf && \
    echo "Protocols h2 http/1.1" >> /etc/apache2/apache2.conf && \
    a2enconf security

# Configure PHP for development with better settings
RUN echo "memory_limit = 512M" > /usr/local/etc/php/conf.d/memory.ini && \
    echo "upload_max_filesize = 100M" > /usr/local/etc/php/conf.d/upload.ini && \
    echo "post_max_size = 100M" >> /usr/local/etc/php/conf.d/upload.ini && \
    echo "max_execution_time = 300" > /usr/local/etc/php/conf.d/execution.ini

# Set working directory
WORKDIR /var/www/html

# Create user with host user/group IDs to avoid permission issues
RUN groupmod -g $GROUP_ID www-data && \
    usermod -u $USER_ID -g $GROUP_ID www-data

# Create all required directories and set permissions
RUN mkdir -p \
        /var/www/html/.cache \
        /var/www/html/log \
        /var/www/html/uploads/avatars \
        /var/www/html/books/covers \
        /var/www/html/books/extracted_content \
        /var/www/html/books/parsed_content \
        /var/www/html/books/user_uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod 777 /var/www/html/log \
    && chmod -R 777 /var/www/html/books


# Add health check
HEALTHCHECK --interval=30s --timeout=10s --start-period=30s --retries=3 \
    CMD curl -f http://localhost/ || exit 1

# Expose ports (80=HTTP, 443=HTTPS, 3000=Node, 9515=ChromeDriver)
EXPOSE 80 443 3000 9515

# Copy entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Set entrypoint
ENTRYPOINT ["docker-entrypoint.sh"]

# Reset environment variable
ENV DEBIAN_FRONTEND=

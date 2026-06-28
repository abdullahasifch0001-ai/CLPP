# =============================================================================
# Dockerfile - Collaborative Learning Platform (CLP)
# Multi-runtime container: PHP 8.2 (Apache) + Python 3 (NLP layer)
# Target platforms: Render / Railway / AWS ECS / any Docker-compatible host
# =============================================================================

FROM php:8.2-apache

# -----------------------------------------------------------------------------
# 1. System dependencies
#    - python3, python3-pip, python3-venv : Python execution layer
#    - libzip, unzip, libpng, libjpeg, freetype : required by PHP extensions
#    - default-mysql-client : handy for debugging DB connectivity in container
# -----------------------------------------------------------------------------
RUN apt-get update && apt-get install -y \
    python3 \
    python3-pip \
    python3-venv \
    python3-dev \
    build-essential \
    libzip-dev \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

# -----------------------------------------------------------------------------
# 2. PHP extensions required by the app
#    - pdo, pdo_mysql : database layer (config/db.php)
#    - mbstring, zip, gd : general file/string handling for uploads
# -----------------------------------------------------------------------------
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql mbstring zip gd

# -----------------------------------------------------------------------------
# 3. Enable Apache mod_rewrite (clean URLs / routing)
# -----------------------------------------------------------------------------
RUN a2enmod rewrite

# -----------------------------------------------------------------------------
# 4. Python virtual environment + NLP/ML libraries
#    Using a venv keeps pip packages isolated from system Python (PEP 668 safe)
# -----------------------------------------------------------------------------
ENV VENV_PATH=/opt/venv
RUN python3 -m venv $VENV_PATH
ENV PATH="$VENV_PATH/bin:$PATH"

RUN pip install --no-cache-dir --upgrade pip \
    && pip install --no-cache-dir \
        pdfplumber \
        spacy \
        scikit-learn \
        python-docx

# Pre-download the spaCy English model at BUILD time (not runtime)
# This avoids a slow/failing first request and keeps the model baked into the image.
RUN python -m spacy download en_core_web_sm

# -----------------------------------------------------------------------------
# 5. Application source
# -----------------------------------------------------------------------------
WORKDIR /var/www/html

# Copy composer files first (if you add Composer later) for layer caching,
# then copy the rest of the application.
COPY . /var/www/html/

# -----------------------------------------------------------------------------
# 6. Permissions
#    Apache (www-data) needs write access to the uploads directory so PHP can
#    save submitted files, and read+execute access to the python_scripts dir.
# -----------------------------------------------------------------------------
RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 755 /var/www/html/uploads \
    && chmod -R 755 /var/www/html/python_scripts

# -----------------------------------------------------------------------------
# 6b. PHP upload limits — must match/exceed the 50MB application-level check
#     in upload_handler.php, or Apache/PHP will reject large files before
#     our own validation code ever runs.
# -----------------------------------------------------------------------------
RUN { \
        echo 'upload_max_filesize=50M'; \
        echo 'post_max_size=55M'; \
        echo 'max_execution_time=120'; \
        echo 'memory_limit=256M'; \
    } > /usr/local/etc/php/conf.d/uploads.ini

# -----------------------------------------------------------------------------
# 7. Apache config: allow .htaccess overrides (needed for mod_rewrite rules)
# -----------------------------------------------------------------------------
RUN { \
        echo '<Directory /var/www/html/>'; \
        echo '    AllowOverride All'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
    } >> /etc/apache2/apache2.conf

# -----------------------------------------------------------------------------
# 8. Expose port 80 (HTTP) - cloud platforms map this to a public URL
# -----------------------------------------------------------------------------
EXPOSE 80

# Apache's default foreground entrypoint is inherited from the base image
# (apache2-foreground), so no CMD override is necessary.

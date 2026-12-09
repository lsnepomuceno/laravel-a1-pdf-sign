# Development / CI image for laravel-a1-pdf-sign.
#
# The PHP version is parameterized so any cell of the CI matrix can be
# reproduced locally. The development host does not need the target version
# installed.
ARG PHP_VERSION=8.4

# `cli` is the threaded build from 8.6 on, and the non-threaded one moved to a
# tag of its own, so the version and the tag have to be chosen separately. The
# gates are measured on the non-threaded build, which is what `compose.yaml`
# asks for on 8.6.
ARG PHP_TAG=cli

FROM php:${PHP_VERSION}-${PHP_TAG}-alpine

# openssl: reading PKCS#12 bundles, and the binary the engine shells out to
# gd / imagick: seal rendering (Intervention Image), through signet-pdf
# bcmath: required by tc-lib-pdf through tc-lib-barcode, a transitive dependency
# pcov: coverage driver
#
# **No verification instruments.** veraPDF, qpdf, pyHanko and the Arlington
# model measure written bytes, and this package writes none: the engine lives
# in lsnepomuceno/signet-pdf and the instruments live with it
# (docs/decisions/0039-the-core-lives-in-signet-pdf.md). Removing them takes a
# headless JRE, a Python venv, a C++ build toolchain and roughly 700 MB out of
# the image.
# **Both extensions are built from a pinned commit rather than installed by
# `pecl`.** PEAR is gone from the 8.6 images, so `pecl` is not there to call,
# and neither released version compiles on 8.6 anyway: pcov 1.0.12 fails on a
# change to `INI_STR` and imagick 3.8.1 on the removal of `XtOffsetOf`. Both
# are fixed in master, so the commit carrying the fix is pinned, on every
# version rather than only on 8.6, so the three images are built the same way.
ARG PCOV_COMMIT=3795c08561d69ca7f55f693492de59a65a6a182d
ARG IMAGICK_COMMIT=892c82d3ae3cbdc88d7949e0bab089f64313ed86

RUN set -eux; \
        apk add --no-cache \
            git unzip libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev \
            imagemagick imagemagick-dev $PHPIZE_DEPS; \
        # **mbstring is compiled into the images up to 8.5 and is not in 8.6.**
        # Laravel requires it, so on 8.6 the toolchain stops at the platform
        # check: Pint is a Box phar and refuses to start before a test runs.
        # Installed only when it is missing, because installing an extension
        # the build already carries makes PHP warn at every startup, and a
        # warning fails the suite.
        if ! php -m | grep -qix mbstring; then \
            apk add --no-cache oniguruma-dev; \
            docker-php-ext-install -j"$(nproc)" mbstring; \
        fi; \
        docker-php-ext-configure gd --with-freetype --with-jpeg; \
        docker-php-ext-install -j"$(nproc)" gd zip bcmath; \
        git clone --filter=blob:none https://github.com/krakjoe/pcov.git /tmp/pcov; \
        git -C /tmp/pcov checkout --quiet "$PCOV_COMMIT"; \
        cd /tmp/pcov && phpize && ./configure --enable-pcov && make -j"$(nproc)" && make install; \
        git clone --filter=blob:none https://github.com/Imagick/imagick.git /tmp/imagick; \
        git -C /tmp/imagick checkout --quiet "$IMAGICK_COMMIT"; \
        cd /tmp/imagick && phpize && ./configure && make -j"$(nproc)" && make install; \
        docker-php-ext-enable pcov imagick; \
        apk del $PHPIZE_DEPS; \
        rm -rf /tmp/pcov /tmp/imagick /tmp/pear; \
        php -m | grep -qx pcov; \
        php -m | grep -qx imagick; \
        php -m | grep -qix mbstring

# Static analysis needs far more than the 128M CLI default.
RUN printf 'memory_limit = 1G\n' > /usr/local/etc/php/conf.d/zz-dev.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

# The bind-mounted checkout belongs to the host user, so git inside the
# container refuses to read it and Composer loses the package version.
RUN git config --global --add safe.directory /app

WORKDIR /app

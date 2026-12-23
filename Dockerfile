# Suivi affaire — le site PHP, servi par Apache.
#
#   docker compose up -d --build      le site + PostgreSQL + MySQL
#
# puis ouvrir http://localhost:8090
#
# Le site seul, sans base de données :
#   docker build -t suivi-affaire .
#   docker run -d --name suivi-affaire -p 8090:80 suivi-affaire

FROM php:8.5-apache

# Les pilotes PDO pour PostgreSQL et MySQL (les serveurs, eux, sont dans docker-compose.yml).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# Réglages de production, et fichiers JSON importés jusqu'à 20 Mo.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'upload_max_filesize = 20M\npost_max_size = 21M\nsession.cookie_httponly = 1\nsession.cookie_samesite = Lax\nsession.save_path = /var/www/sessions\nsession.gc_maxlifetime = 43200\n' > "$PHP_INI_DIR/conf.d/suivi-affaire.ini" \
    # « src/ » contient le code interne : jamais servi au navigateur.
    # Une adresse qui n'existe pas (ou interdite, comme « src/ ») affiche la page 404.php.
    && printf 'ServerName suivi-affaire\nErrorDocument 404 /404.php\nErrorDocument 403 /404.php\n<Directory /var/www/html/src>\n    Require all denied\n</Directory>\n' > /etc/apache2/conf-available/suivi-affaire.conf \
    && a2enconf suivi-affaire \
    # Le dossier des images de fond déposées par les utilisateurs (un volume), hors du site.
    # Et celui des sessions (un volume aussi) : on reste connecté quand le conteneur est reconstruit.
    && mkdir -p /var/www/fonds /var/www/sessions \
    && chown www-data:www-data /var/www/fonds /var/www/sessions \
    && chmod 700 /var/www/sessions

# Uniquement ce que le site sert : pas de .git, pas de fichiers de travail.
COPY index.php dashboard.php avancement.php profil.php utilisateurs.php 404.php fond.php logout.php favicon.ico bg-plain.jpg /var/www/html/
COPY css/ /var/www/html/css/
COPY src/ /var/www/html/src/

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1/index.php') !== false ? 0 : 1);"

# Au démarrage : prépare la base (tables, rôles, compte admin du .env), puis lance Apache.
CMD ["sh", "-c", "php /var/www/html/src/installer.php && exec apache2-foreground"]

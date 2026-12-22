# Suivi affaire — le site PHP, servi par Apache.
#
#   docker compose up -d --build      puis ouvrir http://<serveur>:8090
#
# L'image contient PHP et le code, rien d'autre : pas de Node, pas de Composer, pas d'étape de build.
# SQLite est déjà compris dans l'image officielle de PHP.

FROM php:8.5-apache

# Réglages de production, et fichiers importés jusqu'à 20 Mo.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'upload_max_filesize = 20M\npost_max_size = 21M\n' > "$PHP_INI_DIR/conf.d/suivi-affaire.ini" \
    # Un fichier .apk est proposé au téléchargement avec le bon type.
    && printf 'AddType application/vnd.android.package-archive .apk\nServerName suivi-affaire\n' > /etc/apache2/conf-available/suivi-affaire.conf \
    && a2enconf suivi-affaire \
    # Le dossier de la base de données (un volume) et celui de l'APK (un autre volume).
    && mkdir -p /var/www/donnees /var/www/html/apk \
    && chown www-data:www-data /var/www/donnees

ENV DOSSIER_DONNEES=/var/www/donnees

# Seul « public/ » est visible depuis le navigateur ; « src/ » reste à côté, hors d'atteinte.
COPY public/ /var/www/html/
COPY src/ /var/www/src/
COPY tests/ /var/www/tests/

VOLUME /var/www/donnees
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1/?action=sante') === 'ok' ? 0 : 1);"

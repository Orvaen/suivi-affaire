# La fabrique de l'APK.
#
# L'image contient Java et les outils Android de base (aapt2, d8, zipalign, apksigner).
# Pas de Gradle, pas de Node, pas de React Native : l'application est une seule classe
# Java qui affiche le site. La construire prend quelques secondes.
#
#   docker compose run --rm --build apk

FROM eclipse-temurin:17-jdk-jammy

ENV ANDROID_HOME=/opt/android \
    OUTILS=34.0.0 \
    PLATEFORME=android-34

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip zip \
    && rm -rf /var/lib/apt/lists/* \
    # Le gestionnaire de paquets d'Android, qui sert seulement à télécharger les outils.
    && curl -fsSL -o /tmp/outils.zip https://dl.google.com/android/repository/commandlinetools-linux-11076708_latest.zip \
    && mkdir -p "$ANDROID_HOME" \
    && unzip -q /tmp/outils.zip -d /tmp \
    && yes | /tmp/cmdline-tools/bin/sdkmanager --sdk_root="$ANDROID_HOME" "build-tools;$OUTILS" "platforms;$PLATEFORME" > /dev/null \
    && rm -rf /tmp/outils.zip /tmp/cmdline-tools

ENV PATH="$ANDROID_HOME/build-tools/$OUTILS:$PATH" \
    ANDROID_JAR="$ANDROID_HOME/platforms/$PLATEFORME/android.jar"

WORKDIR /projet
COPY . .

CMD ["sh", "construire.sh"]

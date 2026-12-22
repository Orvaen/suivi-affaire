#!/bin/sh
# Construit l'APK, étape par étape, avec les outils de base d'Android.
#
# Réglages (variables d'environnement, voir docker-compose.yml) :
#   ADRESSE_SERVEUR   adresse du site que l'application ouvre (vide = demandée au premier lancement)
#   VERSION           version affichée, ex. 1.0.0
#   ID_APPLICATION    identifiant Android de l'application
set -eu

ADRESSE_SERVEUR="${ADRESSE_SERVEUR:-}"
VERSION="${VERSION:-1.0.0}"
ID_APPLICATION="${ID_APPLICATION:-com.eitc.suiviaffaire}"
CLE=/cle/suivi-affaire.jks
MOT_DE_PASSE="${MOT_DE_PASSE_CLE:-suivi-affaire}"
# Numéro de build : la date et l'heure. Il doit grandir à chaque version pour qu'Android accepte la mise à jour.
NUMERO="$(date +%y%m%d%H%M | cut -c1-9)"

travail="$(mktemp -d)"
mkdir -p "$travail/assets" "$travail/classes" /sortie

echo "1/6  Adresse du serveur : ${ADRESSE_SERVEUR:-(demandée au premier lancement)}"
printf '%s' "$ADRESSE_SERVEUR" > "$travail/assets/adresse.txt"

echo "2/6  Ressources (icône, manifeste)"
aapt2 compile --dir res -o "$travail/res.zip"
aapt2 link -o "$travail/app.apk" -I "$ANDROID_JAR" --manifest AndroidManifest.xml -A "$travail/assets" \
    --min-sdk-version 24 --target-sdk-version 34 \
    --version-code "$NUMERO" --version-name "$VERSION" \
    --rename-manifest-package "$ID_APPLICATION" \
    "$travail/res.zip"

echo "3/6  Compilation Java"
javac -source 8 -target 8 -classpath "$ANDROID_JAR" -Xlint:-options -nowarn -d "$travail/classes" $(find java -name '*.java')

echo "4/6  Conversion pour Android"
d8 --release --min-api 24 --lib "$ANDROID_JAR" --output "$travail" $(find "$travail/classes" -name '*.class')
(cd "$travail" && zip -q app.apk classes.dex)
zipalign -f -p 4 "$travail/app.apk" "$travail/aligne.apk"

echo "5/6  Signature"
if [ ! -f "$CLE" ]; then
    echo "     Première construction : création de la clé de signature (gardée dans le volume « cle-apk »)."
    keytool -genkeypair -keystore "$CLE" -storepass "$MOT_DE_PASSE" -keypass "$MOT_DE_PASSE" -alias suivi \
        -keyalg RSA -keysize 2048 -validity 10000 -dname "CN=Suivi affaire" > /dev/null 2>&1
fi
apksigner sign --ks "$CLE" --ks-pass "pass:$MOT_DE_PASSE" --out /sortie/suivi-affaire.apk "$travail/aligne.apk"
rm -f /sortie/suivi-affaire.apk.idsig

echo "6/6  Terminé : suivi-affaire.apk, version $VERSION ($NUMERO), $(du -h /sortie/suivi-affaire.apk | cut -f1)"
echo "     À télécharger sur le téléphone depuis la page d'accueil du site : bouton « Application Android »."

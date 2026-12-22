package app.suivi;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.Uri;
import android.os.Bundle;
import android.text.InputType;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.EditText;

import java.io.InputStream;

/**
 * TOUTE L'APPLICATION ANDROID — un seul écran, qui affiche le site Suivi affaire.
 *
 * L'application ne contient ni données ni calcul : tout est sur le serveur.
 * Elle fait quatre choses :
 *   1. ouvrir l'adresse du serveur (celle donnée à la construction, ou celle saisie au premier lancement) ;
 *   2. laisser choisir un fichier sur le téléphone, pour le bouton « Importer » du site ;
 *   3. confier les téléchargements (export CSV) au navigateur du téléphone ;
 *   4. proposer de réessayer ou de changer d'adresse quand le serveur ne répond pas.
 */
public class MainActivity extends Activity {

    private static final int CHOIX_DU_FICHIER = 1;

    private WebView page;
    private SharedPreferences reglages;
    /** Le site attend ici le fichier choisi par l'utilisateur. */
    private ValueCallback<Uri[]> attenteDuFichier;

    @Override
    protected void onCreate(Bundle etat) {
        super.onCreate(etat);
        reglages = getSharedPreferences("reglages", MODE_PRIVATE);
        getWindow().setStatusBarColor(0xFF217346);

        page = new WebView(this);
        setContentView(page);
        page.getSettings().setJavaScriptEnabled(true);
        page.getSettings().setDomStorageEnabled(true);

        page.setWebViewClient(new WebViewClient() {
            @Override
            public void onReceivedError(WebView vue, WebResourceRequest requete, WebResourceError erreur) {
                // On ne réagit que si c'est la page elle-même qui n'a pas pu être chargée.
                if (requete.isForMainFrame()) serveurInjoignable();
            }
        });

        page.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView vue, ValueCallback<Uri[]> retour, FileChooserParams demande) {
                if (attenteDuFichier != null) attenteDuFichier.onReceiveValue(null);
                attenteDuFichier = retour;

                Intent choix = new Intent(Intent.ACTION_GET_CONTENT);
                choix.addCategory(Intent.CATEGORY_OPENABLE);
                // Tous les types : certains téléphones ne reconnaissent pas les fichiers .json.
                choix.setType("*/*");
                startActivityForResult(Intent.createChooser(choix, "Choisir le fichier JSON"), CHOIX_DU_FICHIER);
                return true;
            }
        });

        // Un téléchargement (export CSV) est confié au navigateur du téléphone.
        page.setDownloadListener((adresse, agent, disposition, type, taille) ->
                startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(adresse))));

        if (adresse().isEmpty()) demanderAdresse();
        else page.loadUrl(adresse());
    }

    /** L'adresse du serveur : celle saisie sur ce téléphone, sinon celle donnée à la construction. */
    private String adresse() {
        String saisie = reglages.getString("adresse", "");
        return saisie.isEmpty() ? adresseDeConstruction() : saisie;
    }

    /** Lit le fichier « adresse.txt » rangé dans l'APK par construire.sh. */
    private String adresseDeConstruction() {
        try (InputStream fichier = getAssets().open("adresse.txt")) {
            byte[] contenu = new byte[512];
            int longueur = fichier.read(contenu);
            return longueur <= 0 ? "" : new String(contenu, 0, longueur, "UTF-8").trim();
        } catch (Exception erreur) {
            return "";
        }
    }

    private void demanderAdresse() {
        final EditText champ = new EditText(this);
        champ.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        champ.setHint("http://192.168.1.10:8090");
        champ.setText(adresse());

        new AlertDialog.Builder(this)
                .setTitle("Adresse du serveur")
                .setMessage("L'adresse du site Suivi affaire, comme dans un navigateur.")
                .setView(champ)
                .setCancelable(false)
                .setPositiveButton("Ouvrir", (fenetre, bouton) -> {
                    String saisie = champ.getText().toString().trim();
                    if (saisie.isEmpty()) {
                        demanderAdresse();
                        return;
                    }
                    if (!saisie.contains("://")) saisie = "http://" + saisie;
                    reglages.edit().putString("adresse", saisie).apply();
                    page.loadUrl(saisie);
                })
                .show();
    }

    private void serveurInjoignable() {
        if (isFinishing()) return;
        page.loadUrl("about:blank");

        new AlertDialog.Builder(this)
                .setTitle("Serveur injoignable")
                .setMessage("Impossible d'ouvrir " + adresse() + ".\nVérifiez que le téléphone est sur le réseau de l'entreprise.")
                .setCancelable(false)
                .setPositiveButton("Réessayer", (fenetre, bouton) -> page.loadUrl(adresse()))
                .setNegativeButton("Changer l'adresse", (fenetre, bouton) -> demanderAdresse())
                .show();
    }

    /** Le fichier choisi revient ici : on le transmet au site. */
    @Override
    protected void onActivityResult(int demande, int resultat, Intent donnees) {
        super.onActivityResult(demande, resultat, donnees);
        if (demande != CHOIX_DU_FICHIER || attenteDuFichier == null) return;

        attenteDuFichier.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(resultat, donnees));
        attenteDuFichier = null;
    }

    /** Le bouton « retour » du téléphone revient à la page précédente du site. */
    @Override
    public void onBackPressed() {
        if (page.canGoBack()) page.goBack();
        else super.onBackPressed();
    }
}

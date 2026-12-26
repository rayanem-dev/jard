# Application Android (TWA)

Compilation manuelle : Actions → « Android (paquet signé Jard) ». Rien n'est envoyé au Play Store.

Essayé hors GitHub le 25/12 avec une clé jetable : APK et AAB compilés (`minSdk` 24, `targetSdk` 36, sans R8 : `minifyEnabled false`, sinon plantage au lancement). Le workflow a tourné sur GitHub le 25/12 en mode essai (case « Essai » : clé jetable, aucun secret ; l’APK est gardé 7 jours dans l’artefact `jard-apk-essai`, non publiable sur Play). Le mode essai lance aussi l’APK sur un émulateur Android 14 (réussi le 26/12). Pas encore essayé sur un vrai téléphone.

À faire par le propriétaire (aucune clé dans le dépôt ni dans une conversation) :
1. Créer la clé : `keytool -genkeypair -v -keystore jard-android.keystore -alias jard -keyalg RSA -keysize 2048 -validity 10000`, et la conserver hors du dépôt.
2. Secrets GitHub : `ANDROID_KEYSTORE_B64` (le fichier en base64), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.
3. Relever l'empreinte SHA-256 (`keytool -list -v`), et celle de Play App Signing si l'application va sur le Play Store.
4. Remplacer la liste vide de `web/.well-known/assetlinks.json` par ces empreintes (modèle : `assetlinks.modele.json`), puis publier.

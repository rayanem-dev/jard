#!/usr/bin/env bash
# Sur un émulateur : installer l'APK d'essai, le lancer, échouer s'il plante.
set -eu
adb install build-android/app-release-signed.apk
adb logcat -c
adb shell am start -W -n com.jawladev.jard/.LauncherActivity | tee lancement.txt
grep -q "Status: ok" lancement.txt
sleep 25
adb logcat -d > logcat.txt
if grep -A4 "FATAL EXCEPTION" logcat.txt | grep -q "com.jawladev.jard"; then
  grep -A25 "FATAL EXCEPTION" logcat.txt | head -60
  echo "L'application plante au lancement"; exit 1
fi
echo "Lancement sans plantage"

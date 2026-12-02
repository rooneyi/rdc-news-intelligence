# Modèle de langage sur un GPU RunPod

Le site, la base et le crawler restent sur le VPS. Seul le modèle de langage (Ollama) tourne sur un GPU
loué à l'heure chez RunPod ; le service ML du VPS l'appelle par HTTPS avec un jeton.

```
VPS (service ML) ── HTTPS + jeton ──> https://<POD_ID>-8080.proxy.runpod.net ── Caddy ──> Ollama (127.0.0.1)
```

## Créer le pod (une fois)

1. RunPod → Pods → Deploy. GPU : RTX A4000, RTX 4000 Ada ou RTX A5000 (16–24 Go), Community Cloud pour le prix.
2. Template : « Runpod Pytorch 2.4 » (ou toute image Ubuntu avec `curl`).
3. Edit Template :
   - Container Start Command : `bash -c "curl -fsSL https://rooney-rdc.rooneykalumba.tech/runpod-start.sh | bash"`
   - Expose HTTP Ports : `8080` (retirer les autres)
   - Volume Disk : 20 Go, monté sur `/workspace` (le modèle y reste entre deux redémarrages)
   - Environment Variables : `RDC_TOKEN` = la valeur de `OLLAMA_AUTH_TOKEN` du VPS
     (`grep OLLAMA_AUTH_TOKEN /etc/rdc-news/ml.env` en SSH).
4. Deploy. Le premier démarrage télécharge Ollama et Mistral (≈ 4 Go) : 3 à 5 minutes.
5. Noter l'identifiant du pod (ex. `abc123xyz`) : l'adresse est `https://abc123xyz-8080.proxy.runpod.net`.

## Brancher le VPS

```
sudo sed -i 's#^OLLAMA_HOST=.*#OLLAMA_HOST=https://<POD_ID>-8080.proxy.runpod.net#' /etc/rdc-news/ml.env
sudo sed -i 's#^OLLAMA_MODEL=.*#OLLAMA_MODEL=mistral:7b-instruct-v0.3-q4_K_M#' /etc/rdc-news/ml.env
sudo systemctl restart rdc-ml
```

Et pour que le bot WhatsApp/Telegram ajoute le résumé rédigé : `MESSAGING_LLM_SUMMARY=1` dans `api/.env`,
puis `composer dump-env prod`.

## Coût

Facturé à la seconde tant que le pod tourne (≈ 0,17–0,28 $/h selon la carte). Arrêter le pod (Stop) coupe
la facture GPU ; son identifiant et son adresse restent les mêmes au redémarrage. Pod arrêté : le service ML
retombe sur la réponse sans modèle (sources, dates, recoupement), le site et le bot continuent de répondre.

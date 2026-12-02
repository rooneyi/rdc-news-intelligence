# Production sur le VPS HestiaCP

Site : https://rooney-rdc.rooneykalumba.tech (utilisateur Hestia `rooney`).
Le serveur héberge d'autres sites : pas de Docker, tout tourne en natif à côté d'eux.

| Élément | Où |
|---|---|
| Code | `/home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/app` (racine web = `app/api/public`) |
| `/api/*` | nginx → Apache → PHP-FPM 8.4 (Symfony) |
| Site | `rdc-web.service` (srvx, 127.0.0.1:3010), template nginx `rdcnews` |
| Service ML | `rdc-ml.service` (uvicorn, 127.0.0.1:8010), Ollama du serveur (`mistral:7b-instruct-v0.3-q4_K_M`) |
| Collecte | `rdc-crawler.service` : toutes les 30 min + file de l'admin + vecteurs ; redémarre seul |
| Base | PostgreSQL 18, base `rdc_intel` (pgvector, unaccent) |
| Secrets | `api/.env` (600), `/etc/rdc-news/ml.env`, copie dans `/root/rdc-news/secrets.env` |

Commandes utiles (en root) :

```
systemctl status rdc-crawler rdc-ml rdc-web
journalctl -u rdc-crawler -f
cd /home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/app/api
sudo -u rooney php8.4 bin/console app:user:create votre@email   # créer un compte admin
sudo -u rooney php8.4 bin/console app:crawler:run --historique --limit=2000   # collecte historique à la main
```

Mise à jour depuis le poste de dev : `bash deploy/hestia/update.sh`.

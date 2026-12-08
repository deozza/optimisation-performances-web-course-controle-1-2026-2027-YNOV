# Analyse des performances de la page `/carousel`

Application : site *Guitares Boissières* (Symfony 7.2, Twig, Tailwind CSS, PostgreSQL), hébergée sur
un VPS unique de 2 cœurs / 2 Go de RAM situé au Canada.

Constat du client : depuis la réécriture du site, il n'y a presque plus de visiteurs et le chiffre
d'affaires de la boutique baisse.

**En bref** : la page `/carousel` envoyait **737 Mo de photos** (121 photos d'appareil photo en
pleine résolution, y compris pour des vignettes de 56 px de haut), exécutait **164 requêtes SQL**,
et le site tournait en **mode `dev`**, ce qui ajoute l'en-tête `X-Robots-Tag: noindex` : il demande
à Google de ne pas indexer la page. Après correction, la page initiale pèse **0,32 Mo**, le serveur
répond en **2 ms** (22 ms sans cache), et Lighthouse donne **100/100** en performance, accessibilité,
bonnes pratiques et SEO, sur mobile comme sur ordinateur.

## Sommaire

1. [Introduction : pourquoi la performance est importante](#1-introduction--pourquoi-la-performance-est-importante)
2. [Hypothèses](#2-hypothèses)
3. [Tests et mesures](#3-tests-et-mesures)
4. [Solutions mises en place](#4-solutions-mises-en-place)
5. [Conclusion](#5-conclusion)

---

## 1. Introduction : pourquoi la performance est importante

**Pour les visiteurs et le chiffre d'affaires.** Un visiteur qui attend part. Selon Google, 53 % des
visites sur mobile sont abandonnées si la page met plus de 3 secondes à se charger (Google /
DoubleClick, 2016), et la probabilité de rebond augmente de 32 % quand le temps de chargement passe
de 1 à 3 secondes (Google / SOASTA, 2017). À l'inverse, l'étude *Milliseconds Make Millions*
(Deloitte pour Google, 2020) mesure +8,4 % de conversions en e-commerce pour un site mobile plus
rapide de seulement 0,1 seconde. Pour une boutique, la vitesse se traduit directement en ventes.

**Pour le référencement.** Depuis 2021, Google utilise les *Core Web Vitals* comme signal de
classement : LCP (affichage du plus grand élément, bon ≤ 2,5 s), INP (réactivité, bon ≤ 200 ms) et
CLS (stabilité de la mise en page, bon ≤ 0,1). Un site lent, ou mal adapté au mobile, est moins bien
classé, donc reçoit moins de visiteurs. C'est exactement le symptôme décrit par le client.

**Pour l'hébergement.** Le site tourne sur un seul petit serveur (2 cœurs, 2 Go). Chaque octet
envoyé et chaque milliseconde de calcul par visiteur réduit le nombre de visiteurs que ce serveur
peut accueillir en même temps, et augmente la facture de bande passante.

**Pour la sobriété et l'accessibilité.** Une page de plusieurs centaines de mégaoctets consomme
une grosse part d'un forfait mobile, vide la batterie et est inutilisable avec une connexion
modeste (zones rurales, 4G saturée).

---

## 2. Hypothèses

Ces hypothèses viennent de la lecture du code source, de la configuration et de la base de données,
avant toute mesure.

| # | Hypothèse | Ce qui la suggère dans le code |
|---|-----------|--------------------------------|
| H1 | **Les images sont beaucoup trop lourdes** et toutes chargées immédiatement. | `templates/carousel/index.html.twig` affiche les fichiers originaux (`asset('img/' ~ file.filename_disk)`) : `app/assets/img` pèse 918 Mo pour 230 photos d'appareil photo (Sony ILCE-7M3, jusqu'à 6000×4000 px). Aucun `loading="lazy"`, `srcset`, `width`/`height`, ni format moderne. Les vignettes (`max-h-14`, 56 px) utilisent aussi les originaux. |
| H2 | **Problème de requêtes N+1.** | `CarouselController` fait un `findAll()` puis, dans une boucle, un `find()` par modèle, un `findBy()` par modèle et un `find()` par fichier : 1 + 21 + 21 + 121 = **164 requêtes**, chacune hydratant des entités complètes (26 colonnes pour un fichier) pour n'utiliser qu'un nom de fichier. |
| H3 | **Pas d'index sur les colonnes de jointure.** | Le dump `var/db.sql` ne contient que les clés primaires : rien sur `modeles_files.modeles_id`, `modeles_files.directus_files_id` ni `galaxy.modele`, et aucune clé étrangère. |
| H4 | **Le site tourne en mode développement.** | `app/.env.dist` contient `APP_ENV=dev`, et c'est ce fichier que Symfony lit faute de `.env` sur le serveur. En `dev`, Symfony active le profiler, la barre de debug et le debug du conteneur, et ajoute `X-Robots-Tag: noindex` à chaque réponse. |
| H5 | **Le serveur web n'est pas fait pour la production.** | Le site est servi par `php -S`, le serveur intégré de PHP qui ne traite qu'une requête à la fois. En mode dev, chaque photo passe par Symfony (serveur de développement de l'AssetMapper), qui calcule aussi l'empreinte (hash) de chaque photo pour versionner son URL. Il n'y a ni compression, ni cache HTTP de la page. |
| H6 | **La page est mal référencée et mal adaptée au mobile.** | Pas de `<meta name="viewport">`, pas de `lang`, aucun `alt`, pas de description, titre « Hello CarouselController! », pas de `robots.txt`. |
| H7 | **Le serveur est loin des clients.** | Le VPS est au Canada, alors que le site et ses clients sont français : chaque aller-retour réseau Paris ↔ Canada coûte environ 80 à 100 ms. |

---

## 3. Tests et mesures

### 3.1 Outils

| Outil | Pour mesurer |
|-------|--------------|
| **Lighthouse 12.8.2** (Chrome 158 headless, en ligne de commande) | Scores, Core Web Vitals (FCP, LCP, CLS, TBT, Speed Index), poids et nombre de requêtes, audits détaillés. Profil **mobile** (écran 412×823, 4G lente simulée : RTT 150 ms, 1,6 Mbit/s, CPU ×4) et profil **desktop** (RTT 40 ms, 10 Mbit/s). |
| **Symfony Profiler** (panneaux Doctrine et Performance) | Nombre et durée des requêtes SQL, temps passé dans le contrôleur et dans Twig, mémoire. |
| **curl** (`-w %{time_starttransfer}`) | Temps de réponse du serveur (TTFB), répété 5 fois avec relevé de la médiane, et en-têtes HTTP. |
| **PostgreSQL `EXPLAIN ANALYZE`** | Plan d'exécution de la requête répétée dans la boucle. |
| **Script Python (Pillow)** | Inventaire des photos : poids, dimensions, orientation EXIF. |
| Chrome DevTools (onglet Réseau) | Vérification manuelle de ce que télécharge le navigateur. |
| *WebPageTest* (recommandé) | À utiliser sur le site en ligne pour mesurer l'effet de la distance (test depuis Paris et depuis Montréal). Impossible à utiliser sur un site local. |

### 3.2 Protocole

- Installation exactement comme dans le README : Docker, `php -S`, base chargée depuis `var/db.sql`.
- Mesures **avant** sur la branche `main` d'origine et **après** sur la branche de correction, dans
  le même environnement, juste l'une après l'autre.
- **Mise en garde sur l'environnement.** Les mesures ont été faites avec Docker Desktop sous
  Windows. Le dossier `app/` est partagé entre Windows et le conteneur Linux, et chaque accès à un
  fichier traverse ce partage, qui est lent : environ 10 ms par fichier PHP lu. Les temps serveur
  mesurés dans cette configuration (tableau A) sont donc **très pessimistes**. Pour avoir des
  chiffres représentatifs d'un VPS Linux, l'application a aussi été copiée **dans** le conteneur
  (système de fichiers natif) et mesurée de la même façon (tableau B). Le tableau B fait foi pour
  les temps serveur ; le tableau A sert à comparer avant et après dans les mêmes conditions.

### 3.3 Résultats de l'état initial

#### Images (H1)

| Mesure | Valeur |
|--------|--------|
| Photos affichées sur la page | **121**, toutes téléchargées dès l'ouverture |
| Poids total de ces photos | **737 Mo** (dont 579 Mo pour les seules vignettes de 56 px) |
| Définition moyenne / maximale | 15,9 mégapixels / 6000×4000 px |
| Photos de plus de 5 Mo | 60 |
| Format | JPEG d'origine (110), quelques WebP |
| Audit Lighthouse « Properly size images » | **151 Mo** d'économie possible sur les 153 Mo chargés avant l'arrêt du test |

Temps de téléchargement estimé des 737 Mo : environ 1 minute en fibre (100 Mbit/s), environ 5 minutes
en 4G (20 Mbit/s), et environ **1 heure** avec le débit du profil mobile de Lighthouse. Côté serveur,
**100 visites par jour représenteraient 74 Go de trafic par jour (2,2 To par mois)**.

#### Serveur et base de données (H2, H3, H4, H5)

Profiler Symfony, état initial (mode `dev`, partage Windows) :

| Mesure | Valeur |
|--------|--------|
| Requêtes SQL pour afficher la page | **164** (76 ms de SQL pur) |
| Temps dans le contrôleur | 3 119 ms (surtout l'ORM et le profilage de chaque requête en mode dev) |
| Temps de rendu Twig | 2 126 ms (121 appels à `asset()` qui revérifient chaque photo d'origine) |
| Première requête après démarrage | **53 s** : l'AssetMapper calcule l'empreinte des 737 Mo de photos |
| Requêtes suivantes (TTFB) | 6,2 s |
| Chaque photo | entre **4,5 et 34 s**, car elle passe par le noyau Symfony, et les photos `.JPG` observées étaient servies avec `Content-Type: text/html` |

`EXPLAIN ANALYZE` de la requête répétée 21 fois (`SELECT ... FROM modeles_files WHERE modeles_id = ?`) :
`Seq Scan`, 159 lignes lues pour rien à chaque fois, mais 0,05 ms d'exécution. **Avec 164 lignes,
l'absence d'index (H3) n'est pas encore le problème.** Le vrai coût vient des 164 allers-retours vers
la base et de l'hydratation des entités. L'index deviendra utile quand le catalogue grossira.

En-têtes HTTP renvoyés par `/carousel` :

```
Cache-Control: no-cache, private
X-Debug-Token: 6f3bd7                      <- profiler accessible publiquement
X-Robots-Tag: noindex                      <- « moteurs de recherche : n'indexez pas cette page »
Set-Cookie: main_deauth_profile_token=...
```

`/robots.txt` : 404.

**Tableau B : temps de réponse serveur sur système de fichiers natif (comme sur le VPS), médiane
de 5 requêtes :**

| Code | Environnement | 1re requête | TTFB |
|------|---------------|-------------|------|
| Origine | `dev` (tel que livré) | 1,50 s | **92 ms** |
| Origine | `prod` | 4,57 s | 61 ms |

#### Navigateur (Lighthouse)

| | Mobile | Desktop |
|-|--------|---------|
| Score Performance | 55* | 55* |
| Score Accessibilité | 72 | 84 |
| Score Bonnes pratiques | 93 | 96 |
| Score SEO | **42** | **33** |
| First Contentful Paint | 84,4 s | 60,2 s |
| Largest Contentful Paint | **293,7 s** | 66,0 s |
| Speed Index | 84,4 s | 60,2 s |
| CLS | 0,016 | 0,006 |
| Réponse du document | 9,8 s | 23,2 s |
| Requêtes / poids transféré | 125 / 153 Mo | 125 / 192 Mo |

\* Lighthouse affiche « *The page loaded too slowly to finish within the time limit* » : le test a
été arrêté après 3 minutes alors que la page n'avait pas fini de charger. Le score de 55 est donc
**surévalué** : seules les métriques mesurées avant l'arrêt sont prises en compte, et un CLS et un TBT
proches de 0 remontent artificiellement la note.

Le FCP de plus de 60 s s'explique ainsi : la feuille CSS bloque l'affichage, et elle attend son tour
dans la file de `php -S` derrière les photos de plusieurs mégaoctets.

Principaux audits en échec : `viewport`, `html-has-lang`, `image-alt`, `meta-description`,
`is-crawlable` (« Page is blocked from indexing »), `robots-txt`, `uses-responsive-images`,
`render-blocking-resources`, `uses-long-cache-ttl`, `uses-text-compression`, `unsized-images`.

#### Bilan des hypothèses

| # | Verdict | Preuve |
|---|---------|--------|
| H1 Images | **Confirmée, cause n°1** | 737 Mo, LCP de 294 s sur mobile, 151 Mo d'économie possible selon Lighthouse |
| H2 N+1 | **Confirmée** | 164 requêtes, 3,1 s dans le contrôleur |
| H3 Index | Confirmée, impact faible aujourd'hui | `Seq Scan`, mais 0,05 ms avec 164 lignes |
| H4 Mode dev | **Confirmée, et c'est la cause probable de la perte de visiteurs** | `X-Robots-Tag: noindex`, score SEO de 33 à 42, profiler public |
| H5 Serveur | Confirmée | Une photo à la fois, de 4,5 à 34 s chacune, 53 s au premier affichage, ni compression ni cache |
| H6 SEO / mobile | Confirmée | Audits `viewport`, `lang`, `alt`, `description`, `robots.txt` en échec |
| H7 Distance | Non mesurable en local | À mesurer avec WebPageTest sur le site en ligne (voir 5.3) |

---

## 4. Solutions mises en place

Toutes ces corrections se trouvent dans la Pull Request associée à ce document.

### 4.1 Images : redimensionnement, WebP et chargement progressif (H1, H5)

- **Nouvelle commande `bin/console app:images:optimize`** (`src/Command/OptimizeImagesCommand.php`).
  Elle génère pour chaque photo des copies WebP en 120, 240, 640, 800, 1024 et 1600 px de large
  dans `public/media/{largeur}/` :
  - elle n'agrandit jamais une photo plus petite que la largeur demandée ;
  - elle applique l'orientation EXIF : 23 photos prises en portrait sont stockées couchées avec un
    simple drapeau, que GD ignore ;
  - elle chaîne les redimensionnements (1600 → 1024 → …) pour aller plus vite ;
  - elle écrit `public/media/manifest.json`, qui contient la taille réelle de chaque variante.

  Résultat : **961,7 Mo d'originaux → 34,1 Mo pour toutes les variantes de toutes les photos**.
  Les variantes sont versionnées dans le dépôt pour que le site fonctionne sans étape
  supplémentaire. La commande est à relancer quand de nouvelles photos sont ajoutées.
- **Fonction Twig `responsive_image()`** (`src/Twig/ResponsiveImageExtension.php`). Elle construit
  `src`, `srcset`, `width` et `height` à partir du manifeste : le navigateur télécharge la plus
  petite image suffisamment nette pour son écran.
- **Template** (`templates/carousel/index.html.twig`) :
  - grande photo : `srcset` 640 à 1600 px et `sizes="(min-width: 768px) 38vw, 92vw"` ;
  - vignettes : 120 px, ou 240 px sur écran haute densité ;
  - `loading="lazy"` sur les 120 images sous la ligne de flottaison ;
  - `fetchpriority="high"` sur la seule image LCP ;
  - `decoding="async"` ;
  - `width`/`height` et dimensions CSS fixes (`h-14`, `h-80`/`md:h-[640px]`) pour éviter les
    décalages de mise en page (CLS = 0).
- **Fichiers statiques** : les variantes sont dans `public/`. Elles sont donc servies directement
  par le serveur web, sans démarrer Symfony : **9 ms par image au lieu de 4,5 à 34 s**, avec le bon
  `Content-Type: image/webp`.
- **AssetMapper** (`config/packages/asset_mapper.yaml`) : les 918 Mo d'originaux sont exclus. Ils
  ne sont plus hashés au premier affichage ni copiés lors de `asset-map:compile` : le dossier
  compilé passe à 173 Ko.
- **Dockerfile** : GD n'était compilé ni avec JPEG ni avec WebP, et l'extension `exif` était absente.
  Les deux sont nécessaires à la commande.

### 4.2 Une seule requête SQL au lieu de 164 (H2)

`GalaxyRepository::findCarouselItems()` récupère toute la page en **une seule requête** DQL avec
jointures (`galaxy` → `modeles` → `modeles_files` → `directus_files`). Elle ne sélectionne que les
4 colonnes affichées, sans hydrater d'entités. Le contrôleur ne fait plus qu'appeler cette méthode.

Effet de bord voulu : la page est désormais triée selon le champ `sort` de Directus, c'est-à-dire
l'ordre choisi dans l'administration. Avant, `findAll()` sans `ORDER BY` donnait un ordre physique
non garanti par PostgreSQL. Les photos de chaque guitare gardent leur ordre d'ajout, la première
restant la photo principale.

### 4.3 Index sur les colonnes de jointure (H3)

Migration `Version20261207190000` : index sur `galaxy.modele`, `modeles_files.modeles_id` et
`modeles_files.directus_files_id`. Ils sont aussi déclarés sur les entités (`#[ORM\Index]`) pour que
le mapping Doctrine reste cohérent. Gain négligeable aujourd'hui, mais la requête restera rapide
quand le catalogue grossira.

### 4.4 Passage en production (H4)

- `app/.env.dist` passe à `APP_ENV=prod`. Cela supprime le profiler public, la barre de debug, le
  noyau de debug et surtout l'en-tête **`X-Robots-Tag: noindex`**. Le mode dev reste possible en
  local avec un `.env.local` (voir le README).
- `config/packages/framework.yaml` : `disallow_search_engine_index: false` en prod, pour le rappeler
  explicitement.
- `composer.json` : `asset-map:compile` ajouté aux scripts automatiques. `composer install` produit
  ainsi directement les fichiers CSS et JS compilés, versionnés et servis en statique.

### 4.5 Cache HTTP (H4, H5)

- `#[Cache(maxage: 300, smaxage: 3600, public: true)]` sur le contrôleur : la page est identique pour
  tous les visiteurs, et un navigateur, un proxy ou un CDN peut la garder en cache.
- `framework.http_cache: true` en prod active le reverse proxy de Symfony. La page est servie depuis
  le cache sans exécuter le contrôleur ni interroger PostgreSQL : **2 ms au lieu de 22 ms**.

### 4.6 Référencement, mobile et accessibilité (H6)

- `base.html.twig` : `<html lang="fr">`, `<meta name="viewport">`, `<meta name="description">`.
- Titre et description propres à la page.
- `alt` sur toutes les images, calculé à partir du nom de la guitare (balises HTML et entités
  retirées).
- Mise en page responsive (`flex-col md:flex-row`, `w-full md:w-5/12`) : sur mobile, les colonnes
  s'empilent au lieu d'afficher la version desktop rétrécie.
- `public/robots.txt`.

### 4.7 CSS

Tailwind recompilé en mode minifié (`tailwind:build --minify`) : **13,0 Ko → 7,0 Ko**.

---

## 5. Conclusion

### 5.1 Nouvelles mesures

**Lighthouse.** « Avant » correspond au code d'origine en mode dev, tel que livré. « Après (prod) »
correspond à la configuration livrée dans la PR.

| | Avant – mobile | Après (prod) – mobile | Avant – desktop | Après (prod) – desktop |
|-|---------------:|----------------------:|----------------:|-----------------------:|
| Performance | 55* | **100** | 55* | **100** |
| Accessibilité | 72 | **100** | 84 | **100** |
| Bonnes pratiques | 93 | **100** | 96 | **100** |
| SEO | 42 | **100** | 33 | **100** |
| FCP | 84,4 s | **1,1 s** | 60,2 s | **0,3 s** |
| LCP | 293,7 s | **1,7 s** | 66,0 s | **0,4 s** |
| Speed Index | 84,4 s | **1,9 s** | 60,2 s | **1,1 s** |
| TBT | 0 ms | 0 ms | 0 ms | 0 ms |
| CLS | 0,016 | **0** | 0,006 | **0** |
| Requêtes | 125 (chargement non terminé) | **37** | 125 (chargement non terminé) | **43** |
| Poids transféré | 153 Mo et plus (737 Mo au total) | **0,32 Mo** | 192 Mo et plus (737 Mo au total) | **0,29 Mo** |

Le LCP mobile de 1,7 s est sous le seuil « bon » de Google (2,5 s), alors qu'il était à près de 5 minutes.

Même si le visiteur fait défiler **toute** la page, toutes les photos chargées pèsent **0,74 Mo**
(écran standard) à **1,31 Mo** (écran haute densité), contre 737 Mo : **560 à 1 000 fois moins**.

En mode dev (même environnement que la mesure « avant », pour isoler l'effet du code seul),
Lighthouse donne déjà 89 sur mobile et 90 sur desktop, avec un LCP de 2,0 s et 0,5 s. Le SEO y reste
à 58 à cause de l'en-tête `noindex` et des liens de la barre de debug, qui disparaissent en prod.

**Serveur, système de fichiers natif (tableau B complet, médiane de 5 requêtes) :**

| Code | Environnement | 1re requête | TTFB | Requêtes SQL |
|------|---------------|-------------|------|--------------|
| Origine | `dev` (livré) | 1,50 s | 92 ms | 164 |
| Origine | `prod` | 4,57 s | 61 ms | 164 |
| Corrigé | `dev` | 1,02 s | 31 ms | 1 |
| Corrigé | `prod`, cache HTTP vide | 0,23 s | 22 ms | 1 |
| Corrigé | `prod`, cache HTTP plein | 0,25 s | **2 ms** | 0 |

**Serveur, profiler Symfony (mode dev, partage Windows, mêmes conditions avant/après) :**

| | Avant | Après |
|-|------:|------:|
| Requêtes SQL | 164 | **1** |
| Rendu Twig | 2 126 ms | 246 ms |
| Mémoire | 8 Mo | 4 Mo |
| Première requête après démarrage | 53 s | 6,7 s |
| Temps de service d'une photo | 4,5 à 34 s | 9 ms |

En-têtes de `/carousel` après correction (prod) : `Cache-Control: max-age=300, public, s-maxage=3600`,
**plus de `X-Robots-Tag: noindex`**, plus de profiler ni de cookie de debug.

Toutes les hypothèses mesurables (H1 à H6) sont donc confirmées et corrigées. Le serveur a plus de
40 fois moins de travail par page vue (2 ms au lieu de 92 ms), et chaque visite consomme environ
1 000 fois moins de bande passante, ce qui change complètement la capacité d'un VPS de 2 cœurs.

### 5.2 Limites

- Les temps absolus du tableau A (partage Windows) sont gonflés par l'environnement de test. Le
  tableau B est représentatif d'un serveur Linux.
- H7 (la distance) n'a pas pu être mesurée en local.
- `php -S` reste le serveur décrit dans le README. Il ne traite qu'une requête à la fois et n'est pas
  prévu pour la production (voir ci-dessous).
- Il faut demander à Google de réindexer la page (Search Console) : le retrait de `noindex` ne prend
  effet qu'au prochain passage du robot.

### 5.3 Pistes pour aller plus loin

1. **Rapprocher le site des clients (H7).** Mettre un CDN avec des points de présence en Europe
   (Cloudflare, Bunny, Fastly…) devant le VPS. Les photos et la page HTML (déjà marquée
   `public, s-maxage=3600`) seraient servies depuis Paris au lieu du Canada. Autre option :
   déplacer le VPS en Europe. À mesurer avec WebPageTest depuis Paris, avant et après.
2. **Un vrai serveur web.** Remplacer `php -S` par Nginx ou Caddy avec PHP-FPM (plusieurs requêtes
   en parallèle), activer HTTP/2 ou HTTP/3 et la compression Brotli/gzip (Lighthouse estime encore
   64 Kio d'économie sur le HTML et le CSS), et envoyer
   `Cache-Control: public, max-age=31536000, immutable` pour `/assets` (URLs versionnées) et
   `/media` : ce sont les deux derniers audits Lighthouse en avertissement.
3. **Optimiser PHP en production.** `composer install --no-dev --classmap-authoritative`,
   `composer dump-env prod`, OPcache avec `validate_timestamps=0` et préchargement
   (`config/preload.php`).
4. **Images.**
   - Ajouter l'AVIF, environ 20 à 30 % plus léger que le WebP, via `<picture>`.
   - Générer les variantes au moment de l'upload plutôt qu'avec une commande : Directus, d'où
     viennent les données, sait produire des miniatures à la volée (`/assets/<id>?width=…&format=webp`).
   - Afficher un aperçu flou pendant le chargement.
5. **Repenser la page.** 21 guitares et 121 photos sur une seule page, c'est beaucoup pour un
   « carrousel ». Une vraie pagination ou un carrousel qui ne charge que la diapositive visible
   réduirait encore le HTML (69 Ko) et le travail du navigateur.
6. **Base de données.** Ajouter des clés étrangères et des types corrects : dates en `timestamp`,
   identifiants en `uuid`. Filtrer sur `status = 'published'`.
7. **Mesurer en continu.**
   - Lighthouse CI dans la chaîne de déploiement, avec un budget de performance (par exemple page
     initiale < 1 Mo, LCP < 2,5 s) pour éviter qu'une prochaine réécriture ne casse tout à nouveau.
   - Mesures réelles des visiteurs (CrUX, bibliothèque `web-vitals`) et suivi de l'indexation dans
     la Google Search Console.
   - Test de charge (k6) pour connaître la capacité réelle du VPS de 2 cœurs.

---

### Annexe : reproduire les mesures

```bash
# Serveur : temps de réponse et en-têtes
curl -s -o /dev/null -D - -w "ttfb=%{time_starttransfer}s size=%{size_download}\n" http://127.0.0.1:8888/carousel

# Navigateur : Lighthouse mobile puis desktop
npx lighthouse@12 http://127.0.0.1:8888/carousel --only-categories=performance,accessibility,best-practices,seo --view
npx lighthouse@12 http://127.0.0.1:8888/carousel --preset=desktop --view

# Base de données
psql postgres://postgres:password@localhost/guitareboissieres \
  -c "EXPLAIN ANALYZE SELECT * FROM modeles_files WHERE modeles_id = 'f174b604-58ca-4db9-b41c-5fe4ef99b182'"

# Nombre de requêtes SQL : mode dev (APP_ENV=dev dans app/.env.local), puis profiler
# http://127.0.0.1:8888/_profiler -> dernière requête /carousel -> panneau Doctrine
```

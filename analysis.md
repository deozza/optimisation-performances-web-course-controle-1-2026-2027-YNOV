# Analyse des performances de `/carousel`

## Introduction

La page `/carousel` présente les guitares Boissières. Si les premières photos tardent à s’afficher, un visiteur sur mobile peut quitter la page avant de découvrir les modèles. Le mainteneur signale une baisse du trafic depuis la refonte. Sans statistiques de fréquentation ni accès à la production, le lien entre cette baisse et les performances reste à vérifier.

L’application Symfony, la base PostgreSQL et les fichiers statiques sont hébergés sur un même VPS au Canada, doté de deux cœurs et de 2 Go de RAM. L’analyse s’appuie sur le code et la base locale. La distance entre le serveur et les visiteurs peut augmenter la latence en production.

## Hypothèses

**Le poids des photos est probablement le premier frein côté navigateur.** Le template génère une balise `img` pour chaque photo, sans chargement différé ni variantes adaptées à la largeur d’affichage. Chaque URL distincte peut déclencher une requête HTTP lorsque l’image est absente du cache. Les vignettes sont réduites visuellement par CSS, mais leur URL pointe vers le fichier d’origine. Des photos situées loin sous la zone visible peuvent donc être demandées dès l’ouverture et concurrencer la première grande photo. De plus, les fichiers sont volumineux et certains dépassent 10 Mo. Le navigateur peut mettre du temps à les télécharger et à les décoder, ce qui retarde l’affichage de la page.

**Hypothèse côté serveur avant correction.** Le contrôleur chargeait les entrées de `galaxy`, puis cherchait le modèle, ses liens vers les fichiers et chaque fichier individuellement. Les appels à `find()` sur des identifiants distincts et les requêtes `findBy()` répétées laissaient prévoir une hausse du nombre d’allers-retours avec le nombre d’entrées et de photos, et donc un coût supplémentaire pour générer le HTML.

## Tests et mesures

### État initial

| Indicateur | Valeur | Méthode |
| --- | ---: | --- |
| Entrées de la galerie | 21 | Comptage dans `galaxy` |
| Fichiers image référencés | 121, tous distincts | Jointures `galaxy → modeles → modeles_files → directus_files` |
| Taille cumulée des images référencées | 702,7 Mio | Somme des tailles des 121 fichiers correspondants dans `app/assets/img` |
| Plus gros fichier image référencé | 18,4 Mio | Taille maximale parmi ces 121 fichiers |
| Requêtes de lecture attendues pour la galerie | 164 | Estimation à partir du contrôleur et des données, à vérifier dans le profiler |

L’estimation SQL correspond à une requête pour la galerie, 21 pour les modèles, 21 pour les liens et 121 pour les fichiers. Le poids cumulé est une mesure sur disque. Le volume effectivement transféré dépend notamment du cache et des ressources que le navigateur demande et reçoit.

**Observation sur le serveur local.** Dans les logs, une connexion est acceptée à 10 h 41 min 54 s et le statut HTTP 200 du JPEG correspondant apparaît à 10 h 42 min 18 s, soit 24 secondes plus tard. Une autre connexion journalise un JPEG à 10 h 42 min 04 s. Ces lignes montrent que plusieurs connexions peuvent être ouvertes à la fois. Avec le serveur de développement `php -S` utilisé par défaut dans la procédure du README, les requêtes sont traitées par un seul processus, ce qui peut créer de l’attente derrière les gros fichiers. Les logs ne permettent pas de répartir les 24 secondes entre attente, traitement et transfert, ni de déduire le comportement du serveur de production.

### Protocole avant et après correction

1. Relever le nombre de requêtes et leur durée cumulée dans le panneau Doctrine du profiler Symfony. Vérifier les requêtes répétées. Utiliser `EXPLAIN (ANALYZE, BUFFERS)` sur la requête groupée pour examiner son plan.
2. Avec `curl`, mesurer le TTFB (temps jusqu’au premier octet) du document HTML seul. Faire une requête d’échauffement, puis dix requêtes HTTP 200 et comparer les médianes. Utiliser le même mode Symfony et désactiver le profiler pour cette série.
3. Dans l’onglet Réseau du navigateur, relever le nombre de requêtes image et les octets transférés à l’ouverture, sans défiler et avec le cache désactivé. Examiner la chronologie des requêtes pour repérer les chevauchements et distinguer la mise en file côté navigateur, l’attente du premier octet et le téléchargement. Refaire le relevé après défilement complet pour mesurer le coût de consultation de toute la galerie. Utiliser Lighthouse mobile pour relever le LCP (temps d’affichage du plus grand élément visible) et le CLS (décalages de mise en page). Identifier l’élément LCP dans le rapport.
4. Répéter les mesures après chaque correction avec le même dump, le même navigateur et les mêmes réglages de réseau et de fenêtre. Faire trois passages Lighthouse et comparer leurs médianes.

## Solutions

### Correction SQL appliquée

Le dépôt `GalaxyRepository` récupère désormais les titres, les descriptions et les noms de fichiers avec une seule requête à jointures. Il regroupe les lignes par entrée en PHP. Les jointures externes conservent les entrées sans photo et le template affiche leur texte. L’ordre suit le champ `sort` pour les guitares et l’identifiant du lien pour les photos, ce qui peut changer la photo mise en avant puisque le template utilise le premier fichier.

### Conversion WebP et chargement différé appliqués

Les images de la galerie ont été optimisées et converties en WebP. Le contrôleur utilise les WebP de même nom que les fichiers référencés en base. La première grande photo se charge immédiatement et les autres images utilisent `loading="lazy"`. Les fiches restent présentes dans le HTML et le navigateur déclenche le téléchargement des photos à l’approche de la zone visible.

Des variantes adaptées à la largeur d’affichage, notamment des vignettes dédiées, restent une piste d’amélioration.

## Résultats avant et après la correction SQL

La requête groupée renvoie toujours les 21 entrées et les 121 références d’images du dump. Un test local avec le noyau Symfony a renvoyé un statut 200 et 121 balises image pour la galerie.

| Indicateur du profiler Symfony | Avant | Après |
| --- | ---: | ---: |
| Requêtes Doctrine | 164 | 1 |
| Durée cumulée des requêtes Doctrine | 234,26 ms | 24,50 ms |
| Durée de la requête Symfony | 91 473 ms | 9 587 ms |
| Mémoire affichée | 10,0 Mio | 2,0 Mio |

Le profiler confirme le passage de 164 requêtes Doctrine à une seule. Le temps SQL cumulé a baissé de 209,76 ms sur ces relevés. L’écart de 81,89 s sur la durée de la requête Symfony dépasse largement le gain SQL mesuré. Il faut répéter les essais dans les mêmes conditions pour estimer l’effet de la correction sur le temps de réponse HTTP. La durée relevée par Symfony concerne la requête de la page, tandis que le navigateur télécharge les images dans des requêtes distinctes.

## Résultats avant et après l’optimisation des images

| Indicateur sur disque | Avant | Après |
| --- | ---: | ---: |
| Poids cumulé des 121 images de la galerie | 702,7 Mio | 43,3 Mio |
| Plus gros fichier de la galerie | 18,4 Mio | 2,1 Mio |

Le poids cumulé a diminué d’environ 94 %. Le nombre d’octets transférés à l’ouverture dépend aussi des photos que le navigateur juge proches de la zone visible. Le protocole réseau permettra de mesurer ce volume, ainsi que l’évolution du LCP et du CLS.

## Conclusion

La requête groupée a supprimé les lectures SQL répétées, tout en conservant les 21 fiches et les 121 références d’images. La conversion WebP réduit le poids à transférer et le chargement différé limite les demandes immédiates. Les prochains relevés dans le navigateur permettront de quantifier l’effet sur l’affichage.

Une piste d’amélioration est de charger les fiches par lots. Le serveur pourrait renvoyer les premières guitares, puis récupérer le lot suivant à l’approche du bas de la page ou via un bouton « Voir plus ». En limitant le nombre de guitares avant de joindre leurs photos, chaque requête récupérerait des fiches complètes. Cela réduirait le volume de données traité et le HTML généré au premier affichage. Le chargement différé actuel agit sur le téléchargement des photos, tandis que le chargement par lots réduirait le nombre de fiches présentes au départ. Le gain pourrait être évalué en comparant le poids du HTML et le temps de réponse initial, ainsi que le nombre total de requêtes après défilement complet.

Avec un accès à la production, des mesures depuis les régions où se trouvent les visiteurs aideraient à évaluer l’intérêt de servir les images via un CDN. Les statistiques de fréquentation et les mesures de performance en conditions réelles permettraient ensuite d’étudier le lien avec la baisse de trafic.

# Analyse performance

## Intro

Une page lente = des visiteurs qui partent (surtout sur mobile), donc moins de ventes. Google classe aussi moins bien un site lent (Core Web Vitals : LCP, CLS). Le serveur est petit (2 CPU, 2 Go), donc on ne doit pas le gaspiller.

## Hypothèses

1. Problème N+1 SQL : pour chaque galaxie, le contrôleur fait une requête pour le modèle, une pour modeles_files, puis une requête par image. Ça fait beaucoup de requêtes pour rien.
2. Images énormes : app/assets/img fait 918 Mo, avec des JPG de 10 à 13 Mo affichés en 56 px ou 640 px de haut. Pas de miniatures.
3. Toutes les images se chargent d'un coup : pas de loading="lazy", pas de width/height (le layout bouge pendant le chargement).
4. Aucun cache (ni HTTP, ni applicatif).
5. Doctrine charge des entités complètes (26 colonnes pour directus_files) alors qu'on utilise juste filename_disk.

## Tests et mesures

Outils : Lighthouse (mobile, throttling par défaut), `curl`, `du -sh`, comptage des requêtes SQL dans le code. Tout tourne en local avec Docker (21 galaxies, 121 images).

Avant (code d'origine) :

- 164 requêtes SQL (1 + 21×2 + 121)
- 702 Mo d'images pour la page
- 0 image en lazy loading, pas de cache

Lighthouse sur le code d'origine : score 29/100, FCP 3,4 s, LCP 38,8 s, Speed Index 26,6 s, TBT 3 010 ms, poids total 703 Mo.

## Solutions

Appliquée dans le dépôt :

- Compression des images en gardant les mêmes noms de fichiers (max 1600 px, qualité 75) : 918 Mo -> 38 Mo. La base ne change pas.

Proposées côté PHP (pas appliquées dans ce rendu, je ne maîtrise pas assez le PHP pour faire les corrections) 

Solution avec IA : 

- Remplacer les boucles du contrôleur par **une seule requête avec JOIN** sur galaxy, modeles_files et directus_files, triée par sort.
- Dans le template : loading="lazy" et decoding="async" sur les images, fetchpriority="high" sur la première
- Header Cache-Control: public, max-age=300 sur la réponse.
- Index SQL sur modeles_files.modeles_id et galaxy.modele.

## Conclusion

J'avais testé l'ensemble des corrections :

| Mesure | Avant | Après (toutes corrections) |
|---|---|---|
| Requêtes SQL | 164 | 1 |
| Poids des images de la page | 702 Mo | 24 Mo |
| Images en lazy loading | 0 | 120 / 121 |
| Score Lighthouse | 29 | 50 |
| FCP | 3,4 s | 1,2 s |
| LCP | 38,8 s | 11,4 s |
| Speed Index | 26,6 s | 3,5 s |
| TBT | 3 010 ms | 1 150 ms |
| CLS | 0,022 | 0 |
| Poids total | 703 Mo | 10,3 Mo |

Le gain vient surtout du poids des images. Le score reste moyen (50) parce que le test tourne sur `php -S` en mode dev et que les images n'ont pas de vraies miniatures.

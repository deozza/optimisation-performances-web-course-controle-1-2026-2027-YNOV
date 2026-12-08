# Analyse des performances de la page /carousel

## 1. Introduction

### Le contexte
Depuis la refonte de son site, la boutique de guitares Boissières constate une forte baisse de sa fréquentation, avec des conséquences sur son chiffre d'affaires. Notre mission porte sur la page `/carousel` : en analyser les performances, proposer des corrections et les mettre en oeuvre.

L'application est développée en PHP (Symfony 7), avec Tailwind et une base PostgreSQL. Elle est hébergée au Canada sur un unique serveur virtuel (VPS) de 2 coeurs et 2 Go de RAM. Nous disposons du code source et de la base de données, mais pas d'un accès au serveur.

### Pourquoi la performance compte
- **Les visiteurs abandonnent** une page qui tarde à s'afficher, en particulier sur mobile.
- **Les ventes en dépendent.** Lors d'un test comparatif publié par Vodafone en 2021, une amélioration de 31 % du temps d'affichage principal s'est accompagnée de 8 % de ventes supplémentaires ([étude de cas](https://web.dev/case-studies/vodafone)).
- **Le référencement également.** Google tient compte de la qualité d'affichage des pages dans son classement.
- **Le coût est réel**, pour le visiteur (forfait mobile) comme pour l'hébergement (bande passante, processeur).

La baisse de fréquentation peut avoir deux origines distinctes : des visiteurs qui repartent parce que la page est trop lente, et des visiteurs qui n'arrivent pas parce que le site est mal référencé. Notre analyse examine les deux.

### Notre démarche
Mesurer la situation de départ, formuler des hypothèses, les confronter aux mesures, corriger un point à la fois, puis mesurer de nouveau dans les mêmes conditions.

## 2. Hypothèses

Ces suppositions sur l'origine des problèmes découlent d'un premier examen du code, de la base de données et des fichiers. La partie 3 les confronte aux mesures.

| | Supposition | Ce qui la suggère | Comment la vérifier |
|---|---|---|---|
| Hypothèse 1 | Les images sont trop lourdes et trop grandes pour leur affichage | Les photos d'origine sont envoyées telles quelles | Nous mesurons le poids de la page et son temps d'affichage. |
| Hypothèse 2 | Toutes les images sont chargées en une fois, même hors de l'écran | Aucun chargement différé n'est prévu | Nous comparons les images chargées aux images visibles. |
| Hypothèse 3 | La base de données est interrogée en boucle | Le code lance des requêtes à l'intérieur de deux boucles | Nous comptons les requêtes et mesurons leur durée. |
| Hypothèse 4 | Il manque un index sur une table de liaison (`modeles_files`) | Seuls les identifiants principaux sont indexés | Nous examinons la manière dont la base exécute la recherche. |
| Hypothèse 5 | La configuration n'est pas prête pour la production | L'application démarre en mode développement | Nous contrôlons les réponses du serveur et la compression. |
| Hypothèse 6 | La page est mal préparée pour les moteurs de recherche et l'accessibilité | La structure HTML est très sommaire | Nous relevons les scores et les informations transmises aux moteurs. |

## 3. Tests et mesures

### Métriques retenues
| Métrique | Ce qu'elle mesure | Seuil visé |
|---|---|---|
| LCP (Largest Contentful Paint) | Le temps d'affichage du plus grand élément visible | 2,5 s au plus |
| FCP (First Contentful Paint) | Le temps avant le premier affichage | 1,8 s au plus |
| CLS (Cumulative Layout Shift) | La stabilité de la mise en page pendant le chargement | 0,1 au plus |
| Temps de réponse du serveur | Le délai avant que le serveur commence à répondre | 0,8 s au plus |
| Poids chargé à l'arrivée | Le volume que le visiteur doit télécharger | 3 Mo au plus |
| Requêtes à l'arrivée | Le nombre de fichiers demandés par le navigateur | 50 au plus |
| Requêtes à la base | Le travail demandé à la base de données | 1 à 2 requêtes, en moins de 10 ms |

Les seuils d'affichage et de réponse du serveur sont ceux que recommande Google. Les trois derniers sont les objectifs que nous nous fixons pour cette page.

La réactivité aux actions de l'utilisateur (INP), autre indicateur courant, n'est pas suivie : la page ne propose aucune interaction.

### Outils
| Outil | Usage |
|---|---|
| Lighthouse, intégré à Chrome | Scores et temps d'affichage |
| Outils de développement du navigateur | Images chargées, tailles réelles et tailles affichées |
| Profileur Symfony | Nombre et durée des requêtes à la base |
| `EXPLAIN ANALYZE` (PostgreSQL) | Détail de l'exécution d'une requête |
| `curl` (ligne de commande) | Informations renvoyées avec la page et présence de fichiers |

### Conditions de mesure
Les mesures sont réalisées sur une copie locale de l'application, avec Docker, en mode développement. Cet environnement ne reproduit pas le serveur de production : les valeurs servent à comparer la situation avant et après les corrections, non à prédire les temps réels en ligne.

Lighthouse est lancé en navigation privée, sans extensions, avec ses réglages standard. Ceux-ci simulent un réseau, et sur mobile un appareil, moins rapides que notre poste :

| Mode | Débit simulé | Latence simulée | Processeur |
|---|---|---|---|
| Mobile | 1,6 Mbit/s | 150 ms | ralenti 4 fois |
| Bureau | 10 Mbit/s | 40 ms | non ralenti |

Les résultats variant d'un passage à l'autre, nous retenons la médiane de 3 passages, moins sensible à une mesure atypique.

### Situation de départ
| Mesure | Mobile | Bureau |
|---|---|---|
| Score Performance | 75 | 75 |
| Score SEO (référencement) | 36 | 36 |
| Score Accessibilité | 85 | 85 |
| LCP | **127 s** | **12 s** |
| FCP | 1,3 s | 0,6 s |
| CLS | 0,022 | 0,009 |
| Poids total | 720 Mo | 718 Mo |
| Requêtes | 125 | 125 |

Le score de performance (75) peut sembler correct, car le premier affichage est rapide et la page reste stable. Il masque le problème principal : le temps d'affichage du contenu principal (LCP). Celui-ci varie fortement d'un passage à l'autre (de 69 à 127 s sur mobile, de 10 à 21 s sur ordinateur), mais reste toujours très au-delà du seuil de 2,5 s.

### Hypothèse 1 : des images trop lourdes. Confirmée
- La page compte 121 images, soit 737 Mo. La moitié pèse plus de 3 Mo, la plus lourde 19,3 Mo.
- Une grande image de 3729 x 5612 pixels est affichée en 516 x 640.
- Une vignette de 6000 x 4000 pixels est affichée en 84 x 56.
- À 10 Mbit/s, le téléchargement complet demande environ 10 minutes (valeur calculée).

### Hypothèse 2 : un chargement en une seule fois. Confirmée
Les 121 images sont téléchargées dès l'arrivée sur la page, alors qu'environ 11 sont visibles à l'écran.

### Hypothèse 3 : des requêtes en boucle. Confirmée, avec un effet limité
- Chaque affichage déclenche 164 requêtes à la base, pour seulement 4 requêtes différentes.
- Ces requêtes prennent environ 50 ms, soit la moitié du temps de préparation de la page.
- Une requête regroupée obtient les mêmes données en moins de 1 ms.

Le défaut est réel, mais son effet reste faible : le corriger fait gagner environ 50 ms, alors que les images retardent l'affichage de plusieurs secondes, voire de plusieurs minutes.

### Hypothèse 4 : un index manquant. Écartée
La recherche parcourt effectivement toute la table, mais celle-ci ne compte que 164 lignes et la réponse arrive en 0,08 ms. Un index n'apporterait aucun gain perceptible aujourd'hui.

### Hypothèse 5 : la configuration. Confirmée en partie
- Les fichiers texte (page et feuille de style) ne sont pas compressés.
- Les fichiers statiques, comme les images, sont distribués par l'application elle-même.
- La première réponse après une remise en route prend 1,3 s, contre environ 0,1 s ensuite.
- Les photos dont l'extension est en majuscules (`.JPG`) sont annoncées avec un type incorrect : le serveur de développement de PHP ne reconnaît pas cette écriture. Elles s'affichent malgré tout, et leur format n'est pas en cause.
- En revanche, les images sont bien conservées par le navigateur pendant 7 jours : le problème porte sur la première visite.

Ces constats proviennent de notre environnement local. Sans accès au serveur, nous ne connaissons pas sa configuration réelle.

### Hypothèse 6 : le référencement et l'accessibilité. Confirmée
| Constat | Conséquence |
|---|---|
| La page transmet la consigne « ne pas indexer » (`X-Robots-Tag: noindex`) en mode développement | **Les moteurs de recherche sont invités à ignorer la page** |
| Le fichier `robots.txt` est absent | L'exploration reste possible, mais aucune indication n'est donnée aux robots |
| Le plan du site (`sitemap.xml`) est absent | Les pages sont plus difficiles à découvrir |
| Le titre est « Hello CarouselController! » et aucune description n'est fournie | La présentation dans les résultats de recherche n'incite pas à la visite |
| La langue et l'adaptation aux petits écrans ne sont pas déclarées | L'affichage sur mobile est mal adapté |
| Les images n'ont ni texte alternatif ni dimensions | Les moteurs et les lecteurs d'écran ne peuvent pas les décrire |
| La page est plus large que la fenêtre | Un défilement horizontal gêne la lecture |

Le premier point est le plus critique pour la fréquentation. **Si** le site en ligne fonctionne en mode développement, il n'apparaît pas dans les résultats de recherche, quelle que soit sa rapidité. Nous recommandons de le vérifier avec l'administrateur du serveur ou avec l'outil Google Search Console.

## 4. Solutions

Les solutions sont classées par effet attendu. Toutes sont réalisées dans le code, sans accès au serveur.

| Priorité | Solution | Répond à | Vérification |
|---|---|---|---|
| 1 | Créer des copies des images au format WebP, proches de leur taille d'affichage, et laisser le navigateur choisir la plus adaptée | Hypothèses 1 et 5 | Poids, LCP, CLS |
| 2 | Différer le chargement des images situées hors de l'écran | Hypothèse 2 | Nombre de requêtes au chargement |
| 3 | Lever le blocage de l'indexation et ajouter `robots.txt` et `sitemap.xml` | Hypothèse 6 | Informations transmises, score SEO |
| 4 | Compléter la page : titre, description, langue, textes alternatifs, adaptation aux petits écrans | Hypothèse 6 | Scores SEO et accessibilité |
| 5 | Regrouper les requêtes à la base de données | Hypothèse 3 | Nombre et durée des requêtes |
| 6 | Préparer la mise en production : mode production, fichiers statiques préparés à l'avance, compression | Hypothèse 5 | Temps de réponse, taille transférée |

### Précisions
- **Pour les images**, un essai de conversion montre que les 121 photos passent de 737 Mo à une valeur comprise entre 1,4 et 2,5 Mo, selon la finesse de l'écran. Les originaux sont conservés.
- **Pour leur préparation**, les copies sont créées à l'avance et non à chaque visite : le serveur, limité à 2 coeurs, n'a ainsi aucun calcul supplémentaire à effectuer, et aucune dépendance n'est ajoutée à l'application.
- **Pour le format**, nous retenons le WebP, conçu pour le web : à qualité visuelle comparable, il produit des fichiers plus légers que le JPEG. Il est pris en charge par tous les navigateurs actuels, ce qui évite de conserver une seconde série de copies.
- **Pour la mise en production**, une partie des réglages dépend du serveur. Le code les prépare, mais la personne qui administre le serveur devra les appliquer.

### Objectifs
| Métrique | Départ | Objectif |
|---|---|---|
| LCP sur mobile | 127 s | 2,5 s au plus |
| Poids de la page | environ 720 Mo | moins de 3 Mo |
| Requêtes à la base | 164 | 1 à 2 |
| Score SEO | 36 | 90 au moins |
| Score Accessibilité | 85 | 95 au moins |

## 5. Conclusion

### Bilan de l'analyse
La lenteur provient avant tout des images : 737 Mo sont envoyés à chaque première visite. La base de données et le code du serveur pèsent très peu en comparaison. La baisse de fréquentation peut aussi venir du référencement, la page demandant à ne pas être indexée lorsqu'elle fonctionne en mode développement.

### Nouvelles mesures
Médiane de 3 passages Lighthouse après les corrections, dans les mêmes conditions qu'au départ.

| Mesure | Mobile avant | Mobile après | Bureau avant | Bureau après |
|---|---|---|---|---|
| Score Performance | 75 | **100** | 75 | **100** |
| LCP | 127 s | **1,9 s** | 12 s | **0,5 s** |
| FCP | 1,3 s | 1,0 s | 0,6 s | 0,3 s |
| CLS | 0,022 | 0 | 0,009 | 0 |
| Poids chargé | 720 Mo | **0,57 Mo** | 718 Mo | **0,57 Mo** |
| Requêtes | 125 | 28 | 125 | 28 |
| Score SEO | 36 | 92 | 36 | 92 |
| Score Accessibilité | 85 | 92 | 85 | 96 |

Autres résultats :
- Les requêtes à la base passent de 164 (environ 50 ms) à 2 (4 ms).
- L'ensemble des images de la page pèse désormais 2,4 Mo au lieu de 737 Mo.
- La consigne « ne pas indexer » n'est plus transmise.
- En mode production, le serveur répond en 20 ms et la page compressée pèse 8 Ko.

### Atteinte des objectifs
Les objectifs de temps d'affichage, de poids, de requêtes et de référencement sont atteints. Le score d'accessibilité atteint 96 sur ordinateur, mais 92 sur mobile pour un objectif de 95. Les alertes restantes sur les liens et les contrastes proviennent de la barre de débogage de Symfony, absente en production ; le score sans cette barre n'a pas été mesuré.

Deux requêtes à la base ont été conservées plutôt qu'une, afin de préserver l'ordre d'affichage actuel des guitares.

### Pistes futures
- Ajuster plus finement la taille des grandes images : Lighthouse estime encore environ 360 Ko d'économie possible sur mobile.
- Compresser les fichiers statiques au niveau du serveur web.
- Distribuer les fichiers statiques par un réseau de diffusion (CDN), pour rapprocher les images des visiteurs : le serveur est au Canada et le site est en français.
- Charger les sections au fil du défilement, ou paginer.
- Mettre la page en cache côté serveur.
- Étudier le regroupement des miniatures en une seule image comme dans une spritesheet.
- Suivre la fréquentation et le positionnement (Search Console, Matomo ou Plausible).
- Automatiser la création des copies lors de l'ajout d'une photo.

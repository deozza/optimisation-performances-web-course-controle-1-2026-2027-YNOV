# Analyse des Performances - Page /carousel

## 1. Introduction
La performance d'un site e-commerce est un facteur critique. Un temps de chargement lent entraîne une augmentation du taux de rebond, dégrade le référencement naturel et impacte directement le chiffre d'affaires. De plus, l'application est hébergée sur un VPS modeste (2 cœurs, 2 Go de RAM) situé au Canada. Un code non optimisé peut rapidement saturer ces ressources limitées, rendant le site inutilisable pour les visiteurs.

## 2. Hypothèses
Suite à la refonte, la page `/carousel` présente des ralentissements majeurs. Voici les problèmes identifiés :
- Le contrôleur effectue des requêtes SQL à l'intérieur d'une boucle `foreach`. Pour chaque élément, plusieurs requêtes sont générées pour récupérer les relations (modèles, fichiers, images). Cela surcharge inutilement la base de données.
- Les images sont affichées dans leur résolution d'origine sans compression ni mise en cache, ce qui sature la bande passante et rend le défilement saccadé.
- L'extension PHP `intl` (essentielle pour les performances de Symfony) est manquante. De plus, aucune mise en cache HTTP n'est configurée.

## 3. Tests et Mesures
Pour valider ces hypothèses, nous avons utilisé le Symfony Profiler pour analyser les requêtes SQL et le temps d'exécution serveur, ainsi que les DevTools du navigateur (Onglet Réseau) pour mesurer le poids total de la page.

Les résultats des mesures avant correction sont sans appel : la page générait 164 requêtes SQL pour un temps d'exécution serveur de 391 ms. De plus, le transfert total s'élevait à environ 20 Mo, principalement dû aux images non optimisées.

## 4. Solutions apportées

Pour corriger la récupération des données, j'ai supprimé les requêtes en cascade dans le contrôleur `CarouselController`. J'ai créé une méthode `findCarouselData()` dans `GalaxyRepository` utilisant une requête SQL brute avec des `LEFT JOIN`. Les données sont ensuite formatées en PHP, ce qui a permis de réduire drastiquement le nombre de requêtes.

Pour le rendu client, j'ai ajouté l'attribut `loading="lazy"` sur les balises `<img>` dans le fichier Twig. Ainsi, les images hors écran ne sont plus téléchargées lors du chargement initial.

Concernant l'optimisation serveur, l'analyse des logs via le Symfony Profiler a mis en évidence un message d'alerte recommandant l'installation de l'extension PHP `intl` pour des performances optimales. J'ai donc modifié le `Dockerfile` pour installer cette extension, et j'en ai profité pour nettoyer les couches Docker (`apt-get clean`, regroupement des commandes `RUN`) afin d'alléger l'image finale.

Enfin, pour la mise en cache, j'ai ajouté l'attribut `#[Cache(public: true, maxage: 3600, smaxage: 3600)]` sur la méthode du contrôleur. Les navigateurs et les proxies peuvent désormais conserver la page en cache pendant 1 heure.

## 5. Conclusion et Perspectives

Après application de ces corrections, les mesures montrent une nette amélioration. Les requêtes SQL sont passées de 164 à 2 (une pour la page, une pour la session), et le temps d'exécution serveur est tombé à 10 ms. La requête unique s'exécute quant à elle en 3.82 ms. L'alerte liée à l'extension `intl` signalée par le Symfony Profiler a également disparu suite à la modification du `Dockerfile`, confirmant l'activation correcte de l'extension.

L'application est désormais optimisée côté serveur. Le goulot d'étranglement restant est le poids des images (20 Mo).

Pour les améliorations futures, il serait pertinent de mettre en place un bundle (comme `LiipImagineBundle`) pour redimensionner et compresser les images au format WebP à la volée, ce qui réduirait le poids de la page à moins de 2 Mo. L'utilisation d'un CDN serait également un atout majeur : le serveur étant au Canada, un réseau de diffusion de contenu réduirait considérablement le temps de latence pour les visiteurs européens ou américains. Enfin, sur le long terme, il faudrait modéliser la base de données avec de vraies relations Doctrine (`ManyToOne`, `OneToMany`) plutôt que des identifiants sous forme de chaînes de caractères, ce qui permettrait à Doctrine de gérer les jointures de manière native et sécurisée.
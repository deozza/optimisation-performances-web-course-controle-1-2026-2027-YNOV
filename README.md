# Web performances optimization <!-- omit in toc -->

## Table of content <!-- omit in toc -->

- [About this exercice](#about-this-exercice)
- [Pre requisite](#pre-requisite)
- [How to install](#how-to-install)
- [Objectives](#objectives)
  - [Notation](#notation)
    - [Analysis document](#analysis-document-10)
    - [Programming fixes](#programming-fixes-10)
- [Rendu](#rendu)

## Pre requisite

You need to have these installed on your machine :

- docker engine
- docker compose

`psql` is not required: the database dump is imported through the PostgreSQL
container.

## Objective

You have been contacted by the maintainer of this application to improve the performances of the page `/carousel`. The maintainer notices that, after a rewrite of the website, there are little to none visitors. It impacts the revenue of its shop.

Your goal is to analyze the webpage to spot what could lead to its poor performances, how would you fix them, and try to fix them.

The application has been written in PHP with Symfony 7 and is using Tailwindcss. It pulls data from a postgresql database.

Everything is hosted on a singular VPS, which has 2 CPU cores and 2Go of RAM. The VPS is located in Canada (North America).

You only have access to the application source code and the database. You don't have access to the server that host.

### Notation

#### Analysis document /10

- intro
  - why performance is important
- hypothesis
  - what is wrong with the application
- tests and measurements
  - what metrics confirm your hypothesis
  - what tools you will use to measure/test
- solutions
  - what immediate programming solutions could fix the application
- conclusion
  - new measurements to confirm your solutions
  - what could be done in the future to improve the performances again

#### Programming fixes /10

The pull request containing the programming solutions you chose to do in your analysis document. 

## Installation

```bash
# Step 1 : download the project

git clone https://github.com/<your-username>/optimization-php

cd optimization-php

# Step 2 : initialize the docker containers
# The application is served by Apache on http://127.0.0.1:8888

docker compose up -d --build

docker compose exec optimization-php composer install

# Make sure Apache (www-data) can write its cache and logs
docker compose exec optimization-php chmod -R 777 var/cache var/log

# Step 3 : initialize the database
# db.sql creates the guitareboissieres database and imports the data.
# It is executed from the postgres container so psql is not needed on the host.

docker compose cp app/var/db.sql postgres:/tmp/db.sql
docker compose exec -T postgres psql -U postgres -d postgres -f /tmp/db.sql

# Step 4 : generate the responsive WebP images used by /carousel

docker compose exec optimization-php bin/console app:images:optimize

# Step 5 : clear the cache

docker compose exec optimization-php bin/console cache:clear
```

Your application should now be live at `http://127.0.0.1:8888/carousel`.

### Production mode

For a production-like measurement, run the containers with `APP_ENV=prod`,
compile the assets and warm up the cache:

```bash
APP_ENV=prod APP_DEBUG=0 docker compose up -d --build

docker compose exec optimization-php composer install --no-dev --optimize-autoloader
docker compose exec optimization-php bin/console tailwind:build --minify
docker compose exec optimization-php bin/console asset-map:compile
docker compose exec -u www-data optimization-php bin/console cache:warmup
docker compose exec optimization-php chmod -R 777 var/cache var/log
```

In production, set `opcache.validate_timestamps=0` in `docker/php.ini` and
restart the container so OPcache does not check file timestamps on every
request.

## How to submit

Fork this project by clicking on this button :

![fork button](assets/fork.png)

Github will clone this repository on your account so you won't modify this template.

Once the execice is done, you will do a Pull Request from the Github page of your repository

![pull request](assets/PR.png)

The title of your Pull Request must contain your name, you firstname and you class.

You will then submit the link of your Pull Request in the Moodle app.

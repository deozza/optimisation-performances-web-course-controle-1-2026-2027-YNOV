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
- psql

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

cp app/.env.dist app/.env

docker compose up -d --build

docker compose exec optimization-php composer install --no-dev --optimize-autoloader

# Step 3 : initialize the database

docker compose exec optimization-php php bin/console d:d:c

psql postgres://postgres:password@localhost/guitareboissieres -f app/var/db.sql

# Step 4 : build the pictures and assets (to run again after each deployment)

docker compose exec optimization-php php bin/console app:images:optimize

docker compose exec optimization-php php bin/console tailwind:build --minify

docker compose exec optimization-php php bin/console asset-map:compile

docker compose exec optimization-php php bin/console cache:clear

docker compose exec optimization-php chown -R www-data:www-data var
```

The web server (Apache) is started by the container. To work in development mode, start it with `APP_ENV=dev docker compose up -d`, then install the development dependencies (`docker compose exec optimization-php composer install`) and delete `app/public/assets`.

Your application should now be live at `http://127.0.0.1:8888/carousel`

## How to submit

Fork this project by clicking on this button :

![fork button](assets/fork.png)

Github will clone this repository on your account so you won't modify this template.

Once the execice is done, you will do a Pull Request from the Github page of your repository

![pull request](assets/PR.png)

The title of your Pull Request must contain your name, you firstname and you class.

You will then submit the link of your Pull Request in the Moodle app.

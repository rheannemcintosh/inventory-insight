<img src="public/favicon.svg" alt="Inventory Insight icon" width="80" height="80">

# Inventory Insight

Know what you have, and where it is.

![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![Vue.js](https://img.shields.io/badge/Vue.js-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white)
![Inertia.js](https://img.shields.io/badge/Inertia.js-9553E9?style=for-the-badge&logo=inertia&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?style=for-the-badge&logo=typescript&logoColor=white)
![Pest](https://img.shields.io/badge/Pest-F472B6?style=for-the-badge)
![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)
![SQL Server](https://img.shields.io/badge/SQL%20Server-CC2927?style=for-the-badge)
![Vite](https://img.shields.io/badge/Vite-646CFF?style=for-the-badge&logo=vite&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?style=for-the-badge&logo=docker&logoColor=white)
![GitHub Actions](https://img.shields.io/badge/GitHub%20Actions-181717?style=for-the-badge&logo=githubactions&logoColor=white)
![Azure Container Apps](https://img.shields.io/badge/Azure%20Container%20Apps-0078D4?style=for-the-badge)
![GitHub Packages](https://img.shields.io/badge/GitHub%20Packages-181717?style=for-the-badge&logo=github&logoColor=white)
![Azure SQL](https://img.shields.io/badge/Azure%20SQL-0078D4?style=for-the-badge)
![Claude Code](https://img.shields.io/badge/Claude%20Code-D97757?style=for-the-badge)
![Dependabot](https://img.shields.io/badge/Dependabot-025E8C?style=for-the-badge&logo=dependabot&logoColor=white)

## Contents

- [Overview](#overview)
    - [The Problem](#the-problem)
    - [The Idea](#the-idea)
    - [What Comes Next](#what-comes-next)
- [Features](#features)
    - [Keep Each Place Separate](#keep-each-place-separate)
    - [Map Out Rooms and Storage](#map-out-rooms-and-storage)
    - [Record What Is in Each One](#record-what-is-in-each-one)
    - [See Everything at Once](#see-everything-at-once)
    - [Change It as Things Move](#change-it-as-things-move)
    - [See What Changed](#see-what-changed)
    - [Keep It to Yourself](#keep-it-to-yourself)
- [How It Works](#how-it-works)
    - [Architecture](#architecture)
    - [From Merge to Production](#from-merge-to-production)
- [Getting Started](#getting-started)
    - [Prerequisites](#prerequisites)
    - [Setup](#setup)
    - [Optional Settings](#optional-settings)
    - [Running the Tests](#running-the-tests)
- [License](#license)

## Overview

### The Problem

Everything in a home needs somewhere to live, and a lot of things don't have it. When nobody has decided where something belongs, it gets dumped wherever there is space, and it can't be found later because there was never a right place to look.

Even things that do have a home can be hard to find. People organise in different ways, and where everything is kept usually sits in one person's memory. Labels don't help much on their own: "Box 1" means little without knowing where the box is or what it is for. Moving home makes it harder still, as everything needs a new place at once. [The full problem statement](product/problem-statement.md) sets this out in detail.

Inventory Insight is for two people who share a home: [the Organiser](product/personas.md#persona-1--the-organiser), who decides where things go, and [the Partner](product/personas.md#persona-2--the-partner), who lives with a system they didn't design.

### The Idea

The [vision](product/vision.md) is that everything in a home has a place to live, so everyone who lives there can find what they own, see what they need, and know where it will all go next.

It starts with a map of the places you store things. The map follows how each place is really laid out, from the place itself down to a single box, so every shelf, drawer and box has a clear position. A short description on each one says what belongs there.

The app also records the items kept in each location, with how many there are and when that was last checked. You can see what is in a cupboard without opening it, and tell how far to trust the number.

Today the app covers the map and the items in it, for one person's own places. Searching for an item, marking one as having no home yet and sharing a place with someone else are planned but not built yet.

### What Comes Next

The [product strategy](product/strategy.md) sets the order of work. Next is giving everything a home that both people can find. After that come deciding what is worth keeping, planning a move and knowing when to buy more. The [idea tree](product/capabilities.md) shows everything the product could do, and is also drawn as [a diagram](product/capability_tree.svg).

## Features

### Keep Each Place Separate

Create a place for everywhere you keep things, such as Current Flat, Future Flat and Office. Each one has its own rooms and storage, so two places can both have a Kitchen without getting mixed up.

### Map Out Rooms and Storage

Add locations inside each other, as deep as you need:

> Current Flat › Kitchen › Top Cupboards › Top Cupboard 1 › Shelf 1 › Box 1

Each location is a place, room, furniture group, piece of furniture, shelf, drawer, box or something else, and can have a description. You can skip levels, so a box can sit directly in a room.

### Record What Is in Each One

Add items to any location, from a whole place to a single box. Each item has:

- a **quantity**, which counts whole ones and can be zero
- a **type of use**: Use Up for things used once each, such as passata, Use Until Empty for things used many times, such as face serum, or Keep for things kept until they break, such as scissors
- an **accurate as of** date, for when the quantity was last known to be right.

When you check a cupboard, one button confirms that a quantity is still right today. If it isn't, change it and the date moves too. Correcting an item's name or type of use leaves the date alone, so an old quantity never looks newly checked.

### See Everything at Once

Open a place or a room to see everything inside it as a tree, with the items in each location shown under it. You can close the branches you don't need, and select any location to open it.

### Change It as Things Move

- **Edit** a location's name and description, and change what kind of storage it is. Edit an item's name and type of use.
- **Move** a location or an item somewhere else, even to a different place. Everything inside a location moves with it.
- **Delete** an item, or a location and everything inside it. Before deleting a location, the app tells you how many locations and items that includes.

### See What Changed

Every location shows when it was created and last updated. Its history lists each change to its name, description and kind, and each move, with what it was before and after. It also lists the locations and items that were added, moved in or out, or deleted directly inside it. That helps when a label stops making sense, or something isn't where it used to be.

Each item has the same dates and a history of its own, with every change to its quantity, name, type of use and accurate as of date, and each move.

Your account has the same dates, and a history of changes to your name and email.

### Keep It to Yourself

Everyone has their own account and only sees and changes their own locations and items. You can protect your account with two-factor sign-in or a passkey. The security page shows when two-factor sign-in was turned on, when each passkey was added and when you last changed your password, so a change you didn't expect is easier to notice.

## How It Works

### Architecture

```mermaid
flowchart TB
    Pages["Vue pages<br/>in the browser"]

    subgraph Laravel["Laravel app"]
        Auth["Fortify<br/>accounts and sign-in"]
        Controllers["Controllers<br/>validation and policies"]
        Model["Location and Item models<br/>what can go inside what"]
    end

    DB[("SQL Server<br/>users, locations, items<br/>and activity log")]

    Pages <-->|Inertia| Auth
    Pages <-->|Inertia| Controllers
    Controllers <--> Model
    Auth <--> DB
    Model <--> DB
```

Inventory Insight is a single [Laravel](https://laravel.com/) app. Its pages are [Vue](https://vuejs.org/) components, and [Inertia.js](https://inertiajs.com/) passes data between them and Laravel's controllers, so there is no separate API. [Laravel Fortify](https://laravel.com/docs/13.x/fortify) handles accounts and sign-in.

Controllers check each request, and policies make sure it is for one of the user's own locations or items. Every location is a row in one [SQL Server](https://www.microsoft.com/sql-server) table that points to the location it is inside. The location model checks that each one fits where it is put, so a room can't end up inside a drawer. Items have a table of their own, and each one belongs to the location it is in.

[Laravel Activitylog](https://github.com/spatie/laravel-activitylog) records each change to a location, an item, or a user's name and email, in an activity log table in the same database. The history pages read from it. Passwords and other secrets are never saved there.

### From Merge to Production

```mermaid
flowchart TB
    PR["Pull request"] -->|tests workflow| Checks["Code style, types<br/>and tests"]
    Checks --> Merge["Merge to main"]
    Merge -->|deploy workflow| Image["Production<br/>Docker image"]
    Image --> GHCR["GitHub Packages"]
    GHCR --> ACA["Azure Container Apps"]
    ACA <--> SQL[("Azure SQL")]
```

[GitHub Actions](https://github.com/features/actions) checks every pull request against a real [SQL Server](https://www.microsoft.com/sql-server) database. Merging to `main` builds the production [Docker](https://www.docker.com/) image, stores it in [GitHub Packages](https://github.com/features/packages) and updates the live app on [Azure Container Apps](https://azure.microsoft.com/products/container-apps).

The app runs any new database migrations as it starts. It scales to zero when nobody is using it, and its data is kept in a serverless [Azure SQL](https://azure.microsoft.com/products/azure-sql/database) database.

## Getting Started

The app runs in [Docker](https://www.docker.com/) through [Laravel Sail](https://laravel.com/docs/13.x/sail), which provides [PHP](https://www.php.net/), [Node.js](https://nodejs.org/), [Composer](https://getcomposer.org/) and [SQL Server](https://www.microsoft.com/sql-server).

### Prerequisites

- [Git](https://git-scm.com/downloads)
- [Docker Desktop](https://www.docker.com/products/docker-desktop/)

### Setup

1. Clone the repository:

    ```bash
    git clone https://github.com/rheannemcintosh/inventory-insight.git
    cd inventory-insight
    ```

2. Copy the environment file. It works as it is, but `DB_PASSWORD` becomes the database password, so change it if you share your machine:

    ```bash
    cp .env.example .env
    ```

3. Install the PHP dependencies, using a throwaway container so you don't need PHP on your machine:

    ```bash
    docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html laravelsail/php84-composer:latest composer install --ignore-platform-reqs
    ```

4. Start the app and its database. The first run builds the image, which takes several minutes:

    ```bash
    ./vendor/bin/sail up -d
    ```

5. Create the app key, set up the database and install the frontend dependencies:

    ```bash
    ./vendor/bin/sail artisan key:generate
    ./vendor/bin/sail artisan migrate
    ./vendor/bin/sail npm install
    ```

6. Start the frontend development server, and leave it running:

    ```bash
    ./vendor/bin/sail npm run dev
    ```

The app is at `http://localhost:8000`. Register an account, open **Locations** and create your first place.

To stop the app, run `./vendor/bin/sail down`. Your data is kept for next time.

### Optional Settings

The app needs no API keys. If another project already uses one of its ports, set a free one in `.env` before starting it:

| Variable          | What it sets                                                                |
| ----------------- | --------------------------------------------------------------------------- |
| `APP_PORT`        | The app's port, `8000` by default. Change the port in `APP_URL` to match.   |
| `VITE_PORT`       | The frontend development server's port, `5173` by default.                  |
| `FORWARD_DB_PORT` | The port for connecting a database client to SQL Server, `1433` by default. |

### Running the Tests

The tests need the app running and the frontend built. If the frontend development server is running, stop it with Ctrl+C first, then build:

```bash
./vendor/bin/sail npm run build
```

Check the PHP code style with [Pint](https://laravel.com/docs/13.x/pint) and its types with [Larastan](https://github.com/larastan/larastan), then run the [Pest](https://pestphp.com/) tests. They use their own database, so your data is safe:

```bash
./vendor/bin/sail composer test
```

Check the frontend's formatting, code style and types:

```bash
./vendor/bin/sail npm run check
./vendor/bin/sail npm run types:check
```

## License

Copyright © 2026 Rheanne McIntosh. All rights reserved. This repository is public to view, but no licence is granted to use, copy, modify or distribute the code.

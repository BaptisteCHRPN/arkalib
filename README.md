# ARKALIB
## Introduction
> Arkalib est une application qui permet de créer et de suivre des budgets en toute simplicité sans notion comptable avancée. Cette application est à destination des petites structures telle que des associations.

## Stack technique

| Couche | Technologie |
|---|---|
| Backend | PHP 8.2, Symfony 7.x |
| Templating | Twig |
| Base de données | MySQL 9.1.0 |
| ORM | Doctrine |
| Frontend | Bootstrap / CSS personnalisé |
| Authentification | Symfony Security |
| Emails | Symfony Mailer |

## Pré-requis
Avant d'installer Arkalib, assurez-vous de disposer de :

- **PHP** >= 8.2 avec les extensions : `ctype`, `iconv`, `pdo`, `pdo_mysql`, `intl`, `mbstring`, `xml`, `fileinfo`
- **Composer** >= 2.x
- **MySQL** >= 9.1.0
- **Symfony CLI** (optionnel mais recommandé)

L'assistant d'installation (étape 8) revérifie la version de PHP, les extensions
indispensables, l'accès en écriture au dossier `var/`, la base de données et les
migrations.

## Installation

L'installation se fait en deux temps :

1. **Sur le serveur, en ligne de commande** (étapes 1 à 7) : le code, les dépendances,
   le fichier `.env.local` et la base de données.
2. **Dans le navigateur** (étape 8) : un assistant règle l'instance et crée le premier
   compte administrateur. Tant qu'il n'est pas terminé, toutes les pages renvoient vers lui.

### 1. Cloner le dépôt

```bash
git clone https://github.com/votre-utilisateur/arkalib.git
cd arkalib
```

### 2. Installer les dépendances PHP

```bash
composer install --no-dev --optimize-autoloader
```

### 3. Configurer les variables d'environnement

Copiez le fichier d'exemple et adaptez-le :

```bash
cp .env .env.local
```

Éditez `.env.local` et renseignez au minimum :

```dotenv
# « prod » sur une instance réelle. « dev » demande les dépendances de
# développement : retirez alors --no-dev de l'étape 2.
APP_ENV=prod
APP_SECRET=votre_secret_ici

# URL publique de l'instance : sert à générer les liens absolus
# (invitation, confirmation d'e-mail) hors contexte HTTP.
DEFAULT_URI=http://localhost:8000

DATABASE_URL="mysql://utilisateur:motdepasse@127.0.0.1:3306/arkalib?serverVersion=9.1.0&charset=utf8mb4"

# Serveur d'envoi des e-mails.
MAILER_DSN=smtp://localhost:1025

# Expéditeur par défaut, utilisé tant que l'assistant ou le back-office
# n'en définit pas un autre.
MAILER_FROM_ADDRESS=noreply@mondomaine.tld
MAILER_FROM_NAME=Arkalib

# Pages de présentation publiques (accueil, à propos) : 0 = désactivées,
# « / » renvoie alors vers la connexion ou le tableau de bord.
PUBLIC_SHOWCASE_ENABLED=0
```

Ces valeurs sont techniques et propres au serveur : elles ne se modifient jamais depuis
l'application. Les réglages de l'instance (inscriptions, expéditeur des e-mails…) se
font, eux, dans l'assistant de l'étape 8.

### 4. Créer la base de données et appliquer les migrations

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
```

### 5. Compiler les assets
```bash
php bin/console importmap:install
php bin/console asset-map:compile
```

### 6. Gérer le cache
```bash
php bin/console cache:clear
php bin/console cache:warmup
```

### 7. Lancer le serveur de développement
```bash
# Avec Symfony CLI
symfony serve

# Ou avec PHP built-in
php -S localhost:8000 -t public/
```

L'application est accessible sur [http://localhost:8000](http://localhost:8000).

### 8. Terminer l'installation dans le navigateur

**a. Obtenir un jeton d'installation**, sur le serveur :

```bash
php bin/console arkalib:install
```

La commande affiche un jeton à usage unique. Il prouve que la personne qui installe a
accès au serveur : sans lui, n'importe quel visiteur arrivé le premier pourrait prendre
la main sur l'instance.

- Seule son empreinte est conservée, dans `var/installation_token`.
- Relancer la commande en génère un nouveau et invalide le précédent.
- Une fois l'instance installée, la commande refuse de s'exécuter.

**b. Ouvrir `/installation`** (par exemple [http://localhost:8000/installation](http://localhost:8000/installation)),
coller le jeton, puis suivre les écrans :

| Étape | Écran | Contenu |
|---|---|---|
| 1 | Prérequis | Vérifications du serveur ; « Continuer » n'apparaît que si tout est au vert |
| 2 | Identité | Slogan et e-mail de contact de l'instance |
| 3 | Administrateur | Création du premier compte administrateur (mot de passe de 12 caractères minimum) |
| 4 | Accès | Inscriptions (ouvertes, sur invitation, fermées), vérification de l'adresse e-mail, création d'organisations |
| 5 | E-mails | Nom et adresse d'expéditeur, et envoi d'un e-mail de test à l'administrateur |

**c. Vérifier le récapitulatif et cliquer sur « Terminer l'installation ».** L'instance
est alors verrouillée : le jeton est détruit, l'assistant n'existe plus et vous êtes
renvoyé vers la page de connexion.

Tous ces réglages restent modifiables ensuite dans le back-office, rubrique
« Paramètres de l'instance ».

> Si un compte administrateur existe déjà (créé avec `app:create-user`), l'étape 3 le
> reconnaît et n'en crée pas de second.

### 9. Après l'installation : le back-office

Connecté avec le compte administrateur, ouvrez l'administration (`/admin/backoffice`).
Le tableau de bord liste les **points d'attention** : ce qui reste à faire y apparaît
tant que ce n'est pas réglé.

**Rédiger les mentions légales** (`/admin/mentions-legales`). Un site ouvert au public
doit indiquer qui l'édite et qui l'héberge. À la première ouverture, le formulaire
propose un modèle à compléter (éditeur, hébergeur, données personnelles, cookies) :
remplacez les passages entre crochets, puis enregistrez.

- Le texte s'écrit en Markdown (`##` pour un titre, `**gras**`, `-` pour une liste).
  Le HTML n'est pas interprété : il s'affiche tel quel.
- La page publique est `/mentions-legales`. Tant que rien n'est enregistré, elle
  n'existe pas (404) et les pieds de page n'y renvoient pas.
- Vider le texte retire la page.

**Vérifier l'état de l'instance** (`/admin/etat`). La page reprend les vérifications de
l'assistant (PHP, extensions, dossier `var/`, base de données, migrations) et permet
d'**envoyer un e-mail de test** à votre adresse. Refaites-le après tout changement de
`MAILER_DSN` ou de l'expéditeur.

Les autres réglages (inscriptions, vérification d'e-mail, création d'organisations,
expéditeur) se modifient dans « Paramètres de l'instance » (`/admin/parametres`).

---

### Mettre à jour une instance

```bash
git pull
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console importmap:install
php bin/console asset-map:compile
php bin/console cache:clear
```

Une instance qui a déjà des comptes est reconnue comme installée par les migrations :
l'assistant ne se relance pas, et les réglages gardent le comportement d'avant
(inscriptions ouvertes, vérification d'e-mail exigée, création d'organisations ouverte
à tous). Pensez ensuite à rédiger vos mentions légales et à envoyer un e-mail de test
depuis le back-office (étape 9).

---

### Créer des comptes en ligne de commande

La commande `app:create-user` crée un compte de n'importe quel type, sans passer par
le formulaire d'inscription ni par l'e-mail de confirmation. Elle ne remplace pas
l'assistant : tant que celui-ci n'est pas terminé, l'instance reste verrouillée.

```bash
php bin/console app:create-user <email> <motdepasse> [vérifié] [rôle] [--firstname=Prénom]
```

| Argument | Obligatoire | Défaut | Valeurs |
|---|---|---|---|
| email | oui | — | une adresse valide, non déjà utilisée |
| mot de passe | oui | — | en clair, il est haché avant enregistrement |
| vérifié | non | `true` | `true` / `false` |
| rôle | non | `ROLE_USER` | `ROLE_USER`, `ROLE_ADMIN` |
| `--firstname` | non | — | sans prénom, il sera demandé à la première connexion |

Les arguments optionnels peuvent être omis. Cette forme courte crée un membre
standard, vérifié et prêt à se connecter :

```bash
php bin/console app:create-user membre@mondomaine.tld 'MotDePasse123' --firstname=Camille
```

Et la forme complète permet de choisir le rôle, par exemple pour un administrateur
supplémentaire :

```bash
php bin/console app:create-user admin@mondomaine.tld 'MotDePasse123' true ROLE_ADMIN --firstname=Dominique
```

Le troisième argument correspond au champ `isVerified` de l'entité `User`. À `true`,
le compte est immédiatement utilisable sans confirmation d'adresse, ce qui est utile
tant que le mailer n'est pas configuré. À `false`, le compte est créé mais la
connexion restera bloquée jusqu'à validation de l'e-mail (si l'instance l'exige) —
pratique pour reproduire ce cas en test.

> Le mot de passe étant passé en clair, il reste inscrit dans l'historique de votre
> terminal. Pensez à le changer après la première connexion sur une instance exposée.

---

### Envoi d'emails

En développement, il est recommandé d'utiliser **Mailpit** ou **Mailtrap** pour intercepter les emails sans les envoyer réellement. Adaptez `MAILER_DSN` en conséquence.

**Adresse d'expédition.** Tous les e-mails de l'application (invitation, vérification d'adresse, réinitialisation de mot de passe, changement d'adresse, e-mail de test) partent de l'expéditeur réglé dans l'assistant d'installation ou dans le back-office (« Paramètres de l'instance »). Tant qu'aucun n'est réglé, ce sont `MAILER_FROM_ADDRESS` et `MAILER_FROM_NAME` qui s'appliquent.

Si vous auto-hébergez Arkalib, **utilisez impérativement une adresse appartenant à votre propre domaine**. Une adresse d'un domaine tiers sera rejetée par la plupart des serveurs destinataires (SPF/DKIM), ou refusée à l'envoi par votre propre serveur SMTP. L'e-mail de test (dans l'assistant, puis à tout moment dans « État de l'instance ») permet de le vérifier avant d'inviter qui que ce soit.

Pensez également à ajuster `DEFAULT_URI` : les liens contenus dans les e-mails envoyés hors contexte HTTP (tâches planifiées, commandes CLI) en dépendent.

---

### Fonctionnement

Un utilisateur crée un compte puis rejoint une association — soit en la créant, soit via une invitation. Au sein d'une association, il peut :
- Créer et gérer des budgets
- Organiser les lignes budgétaires en catégories
- Ajouter des transactions (budget réalisé) aux lignes budgetaires afin de comparer le prévisionnel et le réel
- Inviter des membres à rejoindre l'association

Selon les réglages de l'instance, la création de compte est ouverte à tous, réservée aux personnes invitées, ou fermée (comptes créés par un administrateur de l'instance). De même, la création d'associations peut être ouverte à tous ou réservée aux administrateurs.


## Feedback recherché

Je suis développeur junior en reconversion et je cherche des retours honnêtes 
sur ce projet. Les points qui m'intéressent particulièrement :

- **Architecture générale** : j'ai séparé l'application en deux espaces distincts 
  (`member` et `admin`), chacun avec ses propres controllers et templates. 
  Est-ce une approche cohérente ? Que feriez-vous différemment ?
- **Organisation des templates Twig** : je m'y perds parfois moi-même, 
  ce qui est probablement un signal. Tout retour sur la structure est bienvenu.
- **Ce que je ne sais pas que je ne sais pas** : étant junior, mes angles morts 
  sont par définition invisibles pour moi. N'hésitez pas à signaler ce qui vous 
  surprend, même si je n'ai pas pensé à le mentionner.

## Auteur

**Baptiste CHERPIN** — [baptiste@batdev.fr](mailto:baptiste@batdev.fr)

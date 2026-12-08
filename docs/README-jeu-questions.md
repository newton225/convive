# Jeu de questions : mettre en ligne et remettre à zéro

Mémo pour le serveur. Le mode d'emploi du jeu lui-même est dans l'application : page du jeu, bouton
« Mode d'emploi ».

Toutes les commandes se lancent sur le serveur, depuis le dossier de l'application :

```
cd /opt/convive
```

## Mettre en ligne la dernière version

```
bash deploy/deploy.sh
```

Le script sauvegarde, récupère le code, migre la base centrale et celle de chaque organisation, puis
redémarre les services. Aucune autre commande n'est nécessaire.

## Remettre un jeu à zéro après des essais

La commande demande l'organisation et le numéro de l'événement. Les deux se lisent dans l'adresse de la
page du jeu :

```
https://app.devultraapp.com/ORGANISATION/events/NUMERO/quiz
```

Pour le jeu des Oscars :
`https://app.devultraapp.com/oscars-des-soldats-du-palais/events/6/quiz`

**1. Voir ce qui serait effacé, sans rien toucher :**

```
docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan convive:quiz-reset oscars-des-soldats-du-palais 6
```

Vérifier dans le tableau le nom de l'organisation, celui de l'événement et le nombre de questions gardées.

**2. Remettre à zéro (une confirmation est demandée) :**

```
docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan convive:quiz-reset oscars-des-soldats-du-palais 6 --force
```

| Effacé | Gardé |
| --- | --- |
| Les joueurs (téléphones liés aux billets) | Les manches |
| Les réponses | Les questions et leurs propositions |
| Les tirages et les gagnants | Les durées |
| Les lots marqués comme remis | Le journal d'audit |

Ensuite, le jeu revient à « La partie va commencer », même s'il était terminé, et les téléphones doivent le
rejoindre de nouveau. La partie d'essai n'est pas concernée.

**Cette remise à zéro ne s'annule pas.** Après la vraie soirée, elle effacerait les gagnants : ne la lancer
que pour des essais.

## Essayer sans toucher au vrai jeu

Page du jeu, encadré « Partie d'essai » : questions de démonstration, téléphones qui rejoignent avec un
prénom, aucun lot. L'essai s'efface d'un clic, sans aucune commande.

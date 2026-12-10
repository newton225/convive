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
| Les podiums et les gagnants | Les durées |
| Les lots marqués comme remis | Le journal d'audit |

Ensuite, le jeu revient à « La partie va commencer », même s'il était terminé, et les téléphones doivent le
rejoindre de nouveau. La partie d'essai n'est pas concernée.

**Cette remise à zéro ne s'annule pas.** Après la vraie soirée, elle effacerait les gagnants : ne la lancer
que pour des essais.

## Points et gagnants

Un point par bonne réponse. À égalité, le plus rapide sur ses réponses justes l'emporte. L'animateur
affiche le podium à la fin de chaque manche, puis le classement général. La page « Gagnants » liste les
trois premiers de chaque manche et du jeu, pour la remise des lots.

## Les résultats des invités

Après « Terminer le jeu », chaque invité revoit ses gains et ses réponses pendant **3 heures**, sur son
téléphone ou par le bouton « Voir mes résultats » de son billet. La page « Gagnants » de l'organisation
reste, elle, consultable sans limite.

## Essayer sans toucher au vrai jeu

Page du jeu, encadré « Partie d'essai » :

1. Choisir les questions : une copie des vôtres, ou celles de démonstration.
2. Choisir le nombre de cartes fictives (0 : les téléphones rejoignent avec un prénom), puis « Préparer l'essai ».
3. « Voir les cartes » : « Scanner à l'entrée » pour chacune, puis la faire scanner par un téléphone qui a ouvert le QR de l'essai.
4. « Animer l'essai » : même écran et mêmes commandes que le vrai jeu.

Aucun lot, aucune inscription, aucun passage réel. L'essai s'efface d'un clic, sans aucune commande. Un essai fait de
vos questions est réservé à qui peut préparer le jeu (le Propriétaire d'office).

# Changelog plugin Intuis

>**IMPORTANT**
>
>Pour rappel s'il n'y a pas d'information sur la mise à jour, c'est que celle-ci concerne uniquement de la mise à jour de documentation, de traduction ou de texte.

# 03/12/2026
- Nouveau widget (PC et mobile) : maison (mode, planning, zone en cours et heure du prochain changement) et pièce (température, consigne avec − et +, mode, fin du mode manuel, fenêtre, boost, consommation du jour)
- Une seule lecture du cloud toutes les 10 minutes pour tout le plugin (3 appels pour une maison au lieu d'environ 5 par équipement) ; un ordre ne relit plus que sa maison
- Correction : la **consommation** valait toujours 0 ou 1 ; elle est maintenant en **kWh**
- Correction : le cron interrogeait aussi les équipements désactivés
- Correction : la mise à jour du plugin plantait à partir de la deuxième fois (identifiant de la maison)
- Nouvelle commande **Connecté** ; un cloud injoignable ne remplace plus les valeurs par du vide ; jeton expiré renouvelé automatiquement, nouvelle session si le renouvellement est refusé
- Mot de passe et jetons chiffrés dans la base Jeedom ; changer l'identifiant ou le mot de passe rouvre la session
- « Prochaine chauffe » calculée à partir du planning déjà lu, sans appel supplémentaire
- Les commandes renommées gardent leur nom ; les couleurs de fond posées par les anciennes actions sont retirées
- Fenêtre **Planning** refaite : un onglet par planning (le planning actif signalé), une barre par jour avec ses plages et leurs horaires, repère de l'heure actuelle, couleurs selon le type de zone, températures des zones

# 22/09/2024
- Rectification de la récupération du select planning pour récupérer la bonne valeur
- Optimisation du code **PHP** pour enlever les erreurs **PHP Notice & Warning**

# 10/08/2024
- Version minimum **4.4**
- Suppression de la lib **Guzzle** suite à la suppression de **Jeedom** utilise la classe **http** de **Jeedom** à la place
- Renomme **Muller Intuitiv** en **Intuis**
- Change le logo passe sur **Intuis**
- Réorganisation du code du plugin
- Amelioration du refresh token pour ne plus avoir d'erreur et de l'utiliser dans les regles de l'art
- Passe la tuile + les widgets en core v4.4 avec le même principe qu'avant
- Passer en **Full JS**

# 09/02/2024
- Amelioration du refresh token

# 30/07/2023
- Version minimum **4.3.9**
- Rajout du planning dans la gestion du plugin de celui utiliser sur le widget **home**
- Rajout du planning **en cours** sur le widget **home**
- Rajout de la consommation pour chaque **Radiateur**

# 29/04/2023
- Obligation d'utilisation du plugin en v4.2
- Optimisation PHP + JS pour la nouvelle v4.4
- Suppression du composer GuzzleHttp car déjà intégré dans Jeedom

# 28/11/2022
- Déplacer le cron de 10 à 15 mins pour pas chevaucher avec Netatmo
- Pouvoir avoir toutes les maisons
- Rajout : panel pour voir la consommation des radiateurs via l'API
- Fix bug : si erreur de token des codes 502,503,504,404, les ignorés

# 19/04/2022
- Rajout : en fonction du mode utilisé la couleur du widget change
- Rajout : quand on passe en mode manuel, j'ai rajouté le temps qu'il sera dans ce mode là
- Fix bug : affichage avec le théme Legacy
- Fix bug : affichage coté mobile

# 08/04/2022
- Optimisation : utilisation du refresh token pour supprimer les erreur 500
- Fix bug : pour le thermostat + ou -

# 28/02/2022
- Rajout : Récupération des plannings

# 17/02/2022
- Mise en place de l'application Muller Intuitiv

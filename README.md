## Backend 0.19.49 pour la Régie 4.6.3 — 15 décembre 2026

Seule la Régie 4.6.3 peut se connecter. Une autre version reçoit HTTP 426 même avec une session ouverte. Après 30 secondes, le serveur retire les anciennes sessions et les flux associés. Les comptes concernés peuvent se reconnecter avec le client à jour. Le schéma reste en version 35.

Varska dispose de deux prières hors combat par repos long. Les résultats 01 et 75 à 100 coûtent immédiatement 5 points de fatigue. Les autres résultats rejoignent la réserve et coûtent de la fatigue à l’utilisation. Le repos long vide la réserve et rétablit les deux prières des personnages concernés.

Le MJ peut mettre en pochette la pièce examinée depuis la bourse d’un personnage. La correspondance privée permet de choisir un autre MJ ou un joueur comme destinataire.

## Historique du backend 0.19.48 — Version exacte de la Régie

Seule la version 4.6.2 peut se connecter. À chaque livraison, la version annoncée détermine à elle seule la version admise, même pendant la diffusion du Store. Les requêtes des autres clients reçoivent HTTP 426, y compris avec une session existante. Les anciennes sessions et les flux associés sont retirés après le délai de 30 secondes. Le schéma reste en version 35.

La santé publique permet au lanceur de trouver la mise à jour. La déconnexion reste possible. Les pages web d’administration et le Studio web autonome conservent leurs mécanismes propres. Le Studio intégré à la Régie suit le même verrou que la partie.

## Historique du backend 0.19.47 pour le client 4.6.2 — 15 décembre 2026

Les clients 4.5.8, 4.5.9, 4.6.0, 4.6.1 et 4.6.2 sont admis. Les sessions ouvertes sous 0.19.44, 0.19.45 et 0.19.46 restent valides jusqu’à leur expiration. Le schéma reste en version 35.

À partir de la 4.6.2, le joueur vérifie la disponibilité d’une pièce au moment de l’examiner. Une seule lecture suffit, sans écriture ni divulgation du solde réel. Le serveur vérifie de nouveau le métal et la part contrefaite avant tout retrait de cette pièce ou déplacement vers la pochette. Les clones indépendants et les fiches de notes sont exclus des opérations de bourse.

## Candidat backend 0.19.46 pour le client 4.6.1 — 14 décembre 2026

La transition accepte les clients 4.5.8, 4.5.9, 4.6.0 et 4.6.1. Les sessions des générations 0.19.44 et 0.19.45 restent valides jusqu’à leur expiration. Le schéma 35 ajoute les messages privés, les alertes et leurs reçus. Chaque destinataire conserve sa copie et son historique par rôle. Les lectures de jeu des anciens clients et la vue Stream n’interrogent pas cet historique.

La bourse et la pochette partagent la capacité de 100 pièces d’or. La mise de côté conserve la pièce et sa part contrefaite. Le vol réussi et les deux écritures de solde forment une seule transaction. Un échec laisse les soldes intacts et prévient uniquement la victime. Le comptage approuvé par le MJ réconcilie les deux compartiments. Les anciens clients peuvent continuer à jouer, mais la consultation des alertes et de la pochette nécessite la 4.6.1. Une recharge sans aperçu de la pochette est refusée si elle contient des pièces.

## Candidat backend 0.19.45 pour le client 4.6.0 — 14 décembre 2026

La transition accepte les clients 4.5.8, 4.5.9 et 4.6.0. Les sessions du backend 0.19.44 restent actives et le schéma reste en version 34. Le Livre de Quête peut répondre sans renvoyer les contenus inchangés à chaque lecture. Les anciens clients continuent de recevoir le contenu complet autorisé. Cette version corrige aussi les seuils de jets, les durées des effets, les potions sur les scènes privées et le solde apparent après un vol.

## Candidat backend 0.19.44 pour le client 4.5.9 — 13 décembre 2026

La transition admet les clients 4.5.8 et 4.5.9 et annonce 4.5.9 comme mise à jour. La génération 0.19.44 conserve les sessions du backend 0.19.43. Les commandes de jeu appliquent les nouveaux passifs, l’ingestion du poison et les effets configurés des nouveaux objets. Les jets confirmés sont conservés dans la Régie lorsque Discord ne confirme pas leur transmission.

## Candidat backend 0.19.43 pour le client 4.5.8 — 13 décembre 2026

Les poses de matériel vérifient le point et l’étage avant de valider la dépense. Les portes gardent leurs dimensions lors du recalibrage de la grille, et le saignement des objets est écarté. La génération 0.19.43 reprend les sessions du backend 0.19.42.

## Candidat backend 0.19.42 pour le client 4.5.7 — 13 décembre 2026

Duels de statistiques autonomes, passifs de Hira et de Leihr, dégâts de zone partagés et corrections des ressources, des dispositifs et des recharges. Le schéma reste en version 34. La génération de sessions 0.19.41 est conservée pendant le drainage. La politique de connexion admet le client Store 4.5.7.

## Candidat backend 0.19.41 pour le client 4.5.6 — 12 décembre 2026

Le build `client-4-5-6-clone-bourse-20261212-1` corrige les anciens clones qui portent encore la référence à la fiche de leur original. La migration SQL **34** normalise les domaines de ces pions pour que le client **4.5.6** sépare leur inventaire de la fiche du personnage et réserve à cette dernière l’accès au porte-monnaie.

Les connexions exigent toujours le client **4.5.6**. Les sessions ouvertes sous le backend **0.19.40** restent valides jusqu’à leur expiration.

## Candidat backend 0.19.40 pour le client 4.5.6 — 12 décembre 2026

Le build `client-4-5-6-bourse-repos-pdf-secours-20261212-1` ajoute le porte-monnaie, les préréglages de repos enregistrés par compte MJ et la reprise des fiches de secours PDF. Les migrations SQL **32** et **33** ajoutent les tables dédiées au porte-monnaie et aux préréglages à partir du schéma **31**. Les soldes physiques, les contrefaçons et les données de comptage privées restent sous contrôle serveur. La reprise du PDF vérifie les valeurs de départ, la propriété et le mode effectif avant de modifier la fiche.

La connexion exige le client **4.5.6**. Le drainage de **30 secondes** permet aux flux déjà ouverts de recevoir la relève avant leur fermeture et la révocation des anciennes sessions.

## Candidat backend 0.19.39 pour le client 4.5.5 — 10 décembre 2026

Le build `client-4-5-5-scribe-correctifs-20261210-1` ajoute la délégation au scribe, le résumé, l’historique de rédaction et les chapitres à lectorat restreint. Révéler un chapitre conserve les droits de lecture des annotations rédigées en accès restreint. Les longs récits peuvent être enregistrés, modifiés et restaurés sans le plafond de 4 000 caractères par chapitre.

Les dons d’objets par les joueurs revérifient la visibilité du destinataire à la confirmation et emploient l’arrondi de la carte au bord du brouillard. Une confirmation déjà enregistrée n’effectue le transfert qu’une fois.

Les nouvelles connexions exigent le client **4.5.5**. Les sessions de la génération précédente disposent d’une fenêtre de relève de 30 secondes. Le schéma reste en version **31**.

## Backend 0.19.38 pour le client 4.5.4 — 6 décembre 2026

Le build `client-4-5-4-livre-illustre-20261206-1` protège les illustrations par les droits du Livre de Quête. Le MJ organise les chapitres et attribue les quêtes personnelles. Le joueur du personnage concerné peut partager sa quête ou retirer l’accès.

La connexion exige le client **4.5.4**. Le schéma reste en version **31**.

## Candidat backend 0.19.37 pour le client 4.5.3 — 5 décembre 2026

Le build `client-4-5-3-chrono-quetes-20261205-1` synchronise le Chrono entre les vues MJ, Joueur et Stream. Le MJ fixe sa durée et peut l’annuler. Il expire à l’échéance et reste indépendant du Point Strat.

Le Livre de Quête partage les récits avec les lecteurs désignés. Les annotations privées restent visibles par leur auteur. La migration SQL **30** crée un stockage dédié au livre, séparé des sauvegardes d’état et de la diffusion.

Les charges par repos d’une fiche se cumulent entre les scènes, tandis que les délais en tours suivent le combat de la scène. Les pions indépendants conservent leurs propres compteurs. Les compétences préparées sur une scène de travail restent dans cette scène.

La connexion admet uniquement le client **4.5.3**. Le drainage de **30 secondes** laisse les anciennes sessions se synchroniser avant leur révocation.

## Candidat backend 0.19.36 pour le client 4.5.2 — 4 décembre 2026

Le build `client-4-5-2-cinematiques-20261204-1` associe le son de la compétence au même événement que l’animation d’une attaque. Une frappe masquée conserve la confidentialité de son animation et du son associé. Les sons autonomes restent disponibles.

La connexion exige le client **4.5.2** dès l’activation du backend. Le délai de drainage de **30 secondes** clôture les flux déjà ouverts et purge les anciennes générations de sessions. Le client **4.5.2** demande une reconnexion pour ouvrir une session de la nouvelle génération. Le schéma SQL reste **29**.

## Candidat backend 0.19.35 pour les clients 4.5.0 et 4.5.1 — 3 décembre 2026

Le build `client-4-5-1-belier-position-20261203-1` accompagne le correctif Windows du déplacement après Bélier. La connexion admet uniquement les clients **4.5.0** et **4.5.1**. Le minimum est **4.5.0** et la version annoncée est **4.5.1**.

Le MJ peut créer un renfort d’un PNJ pacifique autonome, même sans attaque, comme la Serveuse. Le renfort conserve son camp et son statut hors combat, ainsi que l’absence d’attaque du pion source.

Les sessions ouvertes sous le backend **0.19.34** restent valides jusqu’à leur expiration, y compris les flux temps réel déjà ouverts. Elles conservent leur génération. Les autres générations restent soumises au drainage de **30 secondes**, sans dérogation à la liste des clients admis. Le schéma SQL reste **29**.

## Candidat backend 0.19.34 pour le client 4.5.0 — 3 décembre 2026

Le build `client-4-5-0-empreinte-zones-20261203-1` utilise la grille de l’étage concerné pour les zones carrées et coniques. Le Feu grégeois, la Brume réparatrice et l’Irradiation tiennent compte du bord du pion ou de sa monture dans leurs zones persistantes.

La politique de connexion exige le client **4.5.0**. Le schéma SQL **29** et le drainage des sessions de **30 secondes** restent ceux de la 0.19.33.

## Backend 0.19.18 — client 4.3.1 — 21 novembre 2026

Le build `client-4-3-1-validation-vision-diagnostics-20261121-1` ajoute au journal MJ un regroupement ponctuel des mesures locales de connexion. L’annulation d’une action reste disponible après la libération de sa recharge et préserve les utilisations ultérieures. Les schémas SQL, session, domaines et fiches restent 24/22/1/10.

Le journal d’activité partagé conserve ses contrôles par entrée, sans plafond cumulé sur sa structure. Le serveur purge les anciens reçus d’attaque une fois leurs dépendances closes. Le détail d’annulation peut être compacté lorsque sa conservation dépasse la capacité de stockage. La résolution de l’action utilise ses reçus propres.

La politique de connexion accepte exclusivement le client 4.3.1. Le basculement du backend suit la disponibilité du paquet Windows 4.3.1.

## Backend 0.19.17 — client 4.3.0 — 21 novembre 2026

Les lectures MJ signalent les zones dont les défenses restent à choisir. La validation automatique des dégâts du client 4.3.0 ignore ces zones. Le tableau conserve le choix de chaque défense et les préparations existantes restent utilisables.

## Backend 0.19.16 — client 4.3.0 — 21 novembre 2026

Le build client-4-3-0-coherence-fluidite-20261121-1 corrige la cohérence des scènes, des passages, de l’initiative et des actions de combat. Il maintient la réparation transactionnelle des identifiants hérités des anciennes copies de scènes et rattache la suppression des scènes à celle de leurs documents associés. La synchronisation des sessions et la rétention des données réduisent les écritures et le volume traité. Les schémas SQL, session, domaines et fiches restent 24/22/1/10.

La politique finale accepte exclusivement le client 4.3.0. Appliquer cette politique après disponibilité publique du paquet Windows pour conserver l’accès des participants pendant la transition.

## Backend 0.19.15 — reprise de connexion MJ — 21 novembre 2026

Le build `client-4-2-10-reprise-connexion-20261121-1` répare les identifiants partagés par d’anciennes copies de scènes lors de la première lecture complète par un MJ. Les documents modifiés sont historisés dans la transaction. Le client 4.2.10 et le schéma SQL courant suffisent.

## Backend 0.19.15 — client 4.2.10 — 20 novembre 2026

Le build `client-4-2-10-supra-miroir-20261120-1` prolonge la diffusion du Supra-miroir à 7,6 secondes, avec sa marge de livraison habituelle. Le passage à la **4.2.10** conserve le drainage de 30 secondes des connexions précédentes. Les schémas SQL, session, domaines et fiches restent **24/22/1/10**.

## Backend 0.19.14 — client 4.2.9 — préparation du 17 novembre 2026

Build `client-4-2-9-competences-mana-20261117-1`. Réunit les liaisons des cinématiques de compétences validées, l’Accélération métabolique forcée d’Inho, les tailles ajustables de la toile et le bénéfice du lanceur dans l’Emblème. Le MJ peut régler la réserve de mana des objets compatibles depuis l’inventaire, même rangés et sans pion présent ; la pose et la récupération conservent la même réserve. Les droits, révisions, reçus et frais restent autoritaires ; aucune boucle réseau d’animation supplémentaire.

Corrige la fatigue différée lorsqu’un pion est supprimé et borne l’attente du propriétaire d’un calcul de vision avant de réutiliser son résultat. Les images de la potion élémentaire et de la station sont associées aux modèles exacts sans remplacer les images personnalisées.

La connexion exige **4.2.9** après le basculement, avec drainage des sessions précédentes de **30 secondes**. Schémas SQL/session/domaines/fiche inchangés **24/22/1/10** ; aucune nouvelle migration SQL ni réparation versionnée depuis 0.19.13. Les ajouts de compétences, réglages ciblés et illustrations utilisent la normalisation habituelle, sans import manuel de fiches. La préparation, la qualification, le déploiement et la disponibilité Windows sont attestés séparément.

## Backend 0.19.13 — client 4.2.8 — 14 novembre 2026

Build `client-4-2-8-item-art-dice-verdicts-20261114-1`. Complète les images absentes par identités exactes, conserve les illustrations importées, et réunit Poison rudimentaire avec Fiole de poison mortel uniquement si leurs règles correspondent aux définitions confirmées. Les copies, stocks, emplacements, révisions et propriétés sont conservés ; une personnalisation ou une utilisation en cours empêche la fusion. Aucune nouvelle boucle réseau.

La connexion exige **4.2.8** après le basculement, avec drainage des sessions précédentes de **30 secondes**. Schémas SQL/session/domaines/fiche inchangés **24/22/1/10**. La normalisation existante applique les illustrations et la fusion lors des lectures/écritures habituelles ; aucune correction SQL manuelle n'est nécessaire.

## Backend 0.19.12 — client 4.2.7 — préparation du 10 novembre 2026

Build `client-4-2-7-token-map-scale-20261110-1`. Adaptation autoritaire des gabarits à la grille à la création et à l’arrivée, réglages indépendants par étage, passages atomiques des montures et cavaliers, maintien des tailles de compagnons. Les portes et structures gardent leur géométrie propre ; aucune boucle réseau supplémentaire.

La connexion exige **4.2.7** après le basculement. Les sessions précédentes conservent leur drainage de **30 secondes**, puis les clients 4.2.6 doivent être mis à jour. Schémas SQL/session/domaines/fiche inchangés **24/22/1/10** : aucune nouvelle migration ni import de fiches. Qualification et déploiement sont attestés séparément.

## Backend 0.19.11 — client 4.2.6 — préparation du 8 novembre 2026

Build `client-4-2-6-multiplayer-workbench-20261108-1`. Prépare la mise en service de la base multijoueur optimisée : lectures transactionnelles cohérentes, calculs de vision et de halos réutilisés dans des caches privés à attente bornée, autorité des portes/dispositifs/objets et confidentialité des reçus. Les contrôles de concurrence et les budgets de calcul restent les barrières des futurs ajouts.

La politique de connexion admet exclusivement **4.2.6**. Le basculement de génération conserve le drainage de **30 secondes** des sessions précédentes, puis leur fermeture ; les clients 4.2.5 doivent être mis à jour pour se reconnecter. Le schéma SQL reste **24**, les schémas de session/domaines/fiche restent **22/1/10**. Aucune nouvelle migration ni réparation versionnée des données depuis 0.19.10 ; aucun import de fiches requis. La préparation, les contrôles, le déploiement OVH et la disponibilité Windows sont attestés séparément.

## Maintenance des sources du 8 novembre 2026

Chantier depuis le backend 0.19.10, pour la base cliente 4.2.5 : cohérence transactionnelle des lectures, autorité des portes/dispositifs/objets, confidentialité des reçus, raccords d'ombre et optimisation exacte des calculs de vision et de halos. Les caches privés partagent les calculs identiques avec attente bornée ; les budgets de calcul, l'équivalence visuelle et les scénarios concurrents sont couverts par les contrats automatiques.

Ce push de sources ne déploie pas OVH et ne change pas la politique de connexion. La mise en service et ses versions doivent être qualifiées séparément lors d'une livraison autorisée. Les sections suivantes sont historiques.

## Backend 0.19.7 — client 4.2.2

Build `client-4-2-2-combat-inventory-hira-20261102-1`. Intègre le chantier de combat, potions, inventaires et compétences de Hira ; politique de connexion exacte 4.2.2, drainage des anciennes sessions pendant 30 secondes. Le déploiement est attesté séparément par les reçus de livraison.

## Version 0.19.6 / client 4.2.1 — Temps entre plusieurs MJ

Build `client-4-2-1-map-time-multi-gm-20261030-1`. Les créations de discussions Temps distinguent désormais les comptes MJ authentifiés, même lorsque le client Windows 4.2.1 envoie le même identifiant pour une carte. Le Compte de la Régie continue de traiter les générations ; le changement ne transforme pas ces demandes en générations personnelles.

La correction est compatible avec les clients déjà installés et les anciens reçus sont conservés. Les réessais du même compte restent idempotents, et un reçu privé copié depuis un autre compte reste refusé. Client exact 4.2.1 et schémas SQL 24 / session 22 inchangés ; aucun nouveau paquet Windows nécessaire.

## Version 0.19.5 / client 4.2.1 — préparation locale

Build `client-4-2-1-oppositions-waiting-20261030-1`. Les sources préparent les défenses collectives réservées au MJ, la garantie de Foudroiement et les compteurs d’armes par tour. Le jet ATK préparé reste unique ; les ressources et mouvements attendent la décision MJ. Les compteurs privés sont projetés uniquement à leur propriétaire et peuvent être réinitialisés par le MJ. Schéma SQL 24 conservé.

La politique candidate prévoit le client exact 4.2.1. Aucun push, déploiement OVH ou basculement public n’est effectué pour cette préparation.

Le parcours du Serpent Céleste valide un zigzag complet avant dépenses et déplacements ; les contacts argentés sont limités à un par unité et tour, expirent au prochain tour du lanceur et utilisent les réductions magiques ordinaires. Les contacts appartiennent à l’action d’origine pour l’annulation sans absorber les actions des unités traversantes. Trass porte jusqu’au bord de la carte, inclut les cibles cachées dans la seule décision MJ et ouvre les murs sur une largeur double, avec sillage peint sans effet de jeu. Le Rayon de Lune adopte huit cases de diamètre sans écraser ses coûts ni dégâts périodiques. Les ressources, PV et annulations des clones indépendants suivent leur unité effective.

## Version 0.19.4 / client 4.2.0 — combats, inventaire et brume

Build `client-4-2-0-combat-inventory-mist-20261030-1`. La connexion impose le client exact 4.2.0 ; le schéma SQL 24 est conservé. Les nouvelles sources réunissent les animations et liaisons autoritaires du venin, de la sacoche et de la brume, le déplacement réel de Foudroiement et les corrections d’inventaire et d’annulation qualifiées localement.

Les déplacements de compétences descendent le cavalier au départ effectif, sauf compatibilité monture explicitement configurée. Les baux de mouvement, la portée commune des charges et les empreintes physiques empêchent les déplacements concurrents ; la brume réduit la lecture des unités sans bloquer le déplacement normal. Les copies d’objets restent réservées au MJ, les fioles réutilisables conservent leur identité et les annulations respectent les actions plus récentes. Le Stream reste muet.

Cette entrée décrit le candidat préparé ; le push, la CI, le déploiement OVH et la certification Store restent des preuves distinctes. Le dépôt Store autorisé peut être poursuivi si l’authentification OVH est indisponible. La disponibilité publique et la bascule du serveur doivent être constatées séparément.

## Version 0.19.3 / client 4.1.0 — mains et armes d’inventaire

Comparaison des chargements normalisés sans dépendre de l’ordre des clés JSON. Les compétences résolvent les armes réellement possédées par leur unité sans modifier les mains persistées ; les attaques de base gardent leur exigence d’équipement. Projection des armes utilisables depuis l’inventaire réservée au propriétaire. Schéma SQL 24 conservé.

Émo-sphère utilise le registre commun d’effets cumulables : Protection vaut 25 % par stack, consomme jusqu’à 100 points par impact physique ou magique et conserve le surplus. Les dégâts ignorant l’armure passent sans consommation. La commande MJ `combat.effect.stack` ajuste un stack à la fois avec autorité et reçu idempotent. Les fiches concurrentes ne restaurent pas une réserve déjà dépensée. Les événements visuels attendent la résolution des dégâts ; la cristallisation reste transitoire. Candidat local, sans push ni déploiement.

Les oppositions peuvent configurer un coût à la tentative et un effet déclenché par la réussite du jet, indépendamment du gagnant du duel. Riposte désarmante utilise Agilité, 5 fatigue, 3 tours, 2 usages par repos court et aucun échec amoindri. Un jet d’Agilité réussi désarme un tour complet, même si l’attaque inflige ses dégâts ; les remarquables conservent leur validation MJ. Les règles et le visuel sont des données protégées, les primitives d’opposition et d’état temporisé restent communes.

## Version 0.19.2 / client 4.0.2 — visée et animations de combat

Sources préparées le 27 octobre 2026, build `client-4-0-2-targeted-melee-vfx-20261027-1`. Les zones et cônes conservent leur confirmation avant lancement ; les attaques de mêlée émettent un seul événement visuel autoritatif par frappe, avec projection stricte des deux pions visibles. Les profils suivent les modèles des armes effectivement sélectionnées. Les compétences à dégâts configurés utilisent leurs affectations propres. Aucun import, stock, migration SQL ou déploiement n’est commandé par ce push.

---

## Version 0.19.1 / client 4.0.1 — teintes des terrains

Les matières Acide et Foudre et la teinte par zone sont validées et projetées par le serveur. Les traits de même matière ne sont fusionnés que s’ils partagent la même teinte ; les parties masquées et les identifiants privés restent exclus. Une teinte nulle conserve la représentation historique sans nouveau champ. Les droits MJ, limites et schémas SQL/session/fiche 24/22/10 restent inchangés.

Build `client-4-0-1-terrain-hue-vfx-20261025-1`, client exact 4.0.1. Aucun import de fiche ou ajout de stock ; ne pas rejouer la dotation de Mania déjà appliquée en 4.0.0. Qualification, déploiement et politique publique sont constatés séparément.

---

## Version 0.19.0 / client 4.0.0 — magie et terrains

Animations spatiales liées aux attaques par catalogue de données protégé, terrains peints avec projection de visibilité stricte, souffle conique avec garde de Chance et choix MJ des esquives, réductions d’armure persistantes et aperçu de zones pendant le déplacement. Les suppressions d’inventaire permettent de choisir une quantité, avec validation atomique des propriétaires, objets liés, dispositifs et exemplaires en attente. Les composants consommés ne sont jamais remboursés par l’échec amoindri.

Build candidat `client-4-0-0-elemental-effects-20261025-1`, client exact **4.0.0**, schémas SQL/session/fiche **24/22/10** conservés. **Publication autorisée le 25 octobre 2026 après audit global et qualification.** La présence de ces sources ne prouve pas le déploiement : la santé publique et le verrou exact sont contrôlés après basculement. La configuration ciblée de Mania reste à appliquer avec ses gardes lors de cette livraison.

---

## Version 0.18.55 / client 3.7.9

Réutilisation des masques de visibilité par géométrie et par origine, entre requêtes PHP, pour éviter les recalculs complets lors d'un changement sans impact sur la vision. Les mouvements conservent les calculs des unités immobiles. Le calcul à froid réutilise les index de murs et réduit les appels au cœur des boucles, avec comparaison octet par octet à l'ancien moteur. Brouillard, lumières, vision nocturne, dimensions et portée font partie de l'invalidation ; droits et projections restent calculés sur l'état courant.

Cache privé borné hors de la racine publique, fichiers atomiques, contrôle d'intégrité et recalcul en cas d'indisponibilité. Aucun changement de schéma, de fiche ou de client Windows.

Build `client-3-7-9-vision-cache-20261024-1`, client exact **3.7.9**. Inclut les correctifs de 0.18.54 ; basculement groupé unique depuis 0.18.53.

---

## Version 0.18.54 / client 3.7.9

Lecture publique Stream limitée à la scène diffusée, sans présence MJ inutile, dispositifs et projections de confidentialité préservés. Échec amoindri : remboursement atomique et idempotent de la fatigue uniquement sur le lancement raté, avec validation différée et clones indépendants. Mana et PV restent dépensés ; aucune modification de schéma ni import de fiche.

Build `client-3-7-9-stream-resilience-fatigue-20261024-1`, client exact **3.7.9**.

---

## Version 0.18.53 / client 3.7.8

Dégagement autoritaire d’un chevauchement existant, empreinte de la monture pour les actions de ses cavaliers et passage groupé préservé. Les portées, zones circulaires et attaques sur trajet partagent la même géométrie, sans modifier l’identité ni les ressources des cavaliers. Droits, brouillard, tours et reçus restent autoritatifs.

L’édition d’un modèle peut enregistrer simultanément la taille et les PV d’un exemplaire ciblé, sous garde de révision et avec un seul reçu. Elle réutilise la commande de configuration physique existante ; un conflit annule l’ensemble de la sauvegarde.

Build `client-3-7-8-passages-montures-20261023-1`, client exact **3.7.8**. Schémas SQL/session/fiche **24/22/10**, sans migration et sans import de fiches.

## Version 0.18.52 / client 3.7.7

Le verrou de version accompagne la plaque de sélection et le bouton Fiche perso, ainsi que les nouveaux réglages génériques de combat : condition d’activation en pourcentage de PV, bonus combinés aux statistiques et aux dégâts, protection des échecs critiques sur tous les jets, auras mobiles et attaque liée à une arme avec plusieurs dégâts sur une cible isolée. Les calculs et les reçus restent autoritatifs ; aucune règle ne dépend du nom d’un personnage ou d’une compétence.

Build `client-3-7-7-plaque-fiche-20261022-1`, client exact **3.7.7**. Schémas SQL/session/fiche **24/22/10**, sans nouvelle migration de schéma. La configuration ciblée des compétences de Gohachu et de la portée de sa chaîne est consignée séparément, avec sauvegarde et journal de synchronisation.

## Backend 0.18.50 — Régie 3.7.6

Titres honorifiques cumulatifs, fortune narrative à six niveaux, validations et droits MJ, calcul des statistiques partagé et instantanés indépendants sans double fatigue. Aucun import de fiches ni migration SQL.

# Backend 0.18.49 — client exact 3.7.5

Build `client-3-7-5-inventaires-lots-favoris-20261021-1`. Transfert atomique de lots avec révision par exemplaire et reçu persistant, contrôle de chaque objet lié et dispositif, favoris par compte et unité effective. Projection privée des favoris et contrôle indépendant des clones qui conservent une référence de fiche. Aucun import de fiche ni changement de schéma ; SQL/session/fiche **24/22/10**. Le verrou autorise exclusivement **3.7.5**.

## Backend 0.18.48 — client exact 3.7.4

Build `client-3-7-4-inventaires-lisibles-20261021-1`. Identité commune des modèles, refus des collisions de noms, réutilisation des objets rapides compatibles avec notes par exemplaire et noms distincts pour les créations liées aux compétences. Les droits, propriétés d’armes, propriétaires, stocks et reçus restent autoritatifs.

Les joueurs peuvent fouiller les pions morts visibles à une case maximum de leur bord, avec un pion contrôlé en état d’agir. Le menu permet de voir les objets autorisés et de les prendre directement dans l’inventaire choisi. Les objets liés et les dispositifs restent protégés ; les stocks sont mis à jour sans duplication. Réanimation, éloignement, étage, pause ou perte du contrôle retirent cet accès. Le MJ dispose sur chaque plaque d’un accès « Donner des objets » pour transférer directement depuis un pion vivant ou mort, sans limite de distance. Le titre et la fermeture du menu restent au-dessus de la liste défilante.

Le verrou accepte uniquement **3.7.4**, refuse notamment **3.7.3** et **3.7.5**, et conserve le délai de transition de session de trente secondes. Schémas SQL/session/fiche : **24/22/10**. Aucun import de fiche ni nettoyage de catalogue automatique.

## Backend 0.18.47 — client exact 3.7.3

Build `client-3-7-3-objets-pieges-20261019-1`. Catalogue commun et suppression atomique avec inventaires/scènes, objets utilisables configurables (dégâts, effets périodiques, états, bonus aux attaques, invocation) et pièges avec validation MJ et oppositions. Les pièges au passage fonctionnent seulement en combat, y compris dans une autre scène manipulée par le MJ. Les révisions, reçus persistants et contraintes de file protègent les réponses tardives et les usages concurrents.

Le parseur commun accepte la multiplication de gauche à droite et les parenthèses. Les soins en pourcentage acceptent une formule additionnelle ; les bonus temporaires d'initiative emploient le moteur de statistiques commun. Les schémas SQL/session/fiche restent **24/22/10**. Aucun import de fiche ni migration à rejouer. Le verrou accepte exclusivement **3.7.3** et refuse notamment **3.7.2** et **3.7.4**. Le changement de génération applique le délai de transition de session de trente secondes existant. Les preuves de déploiement et de distribution Windows sont distinctes.

# Backend 0.18.46 — client exact 3.7.2

Build `client-3-7-2-stream-visuels-20261019-1`. Les Jokers et jets révélés gardent leur résultat animé après anonymisation de la projection publique. Les filtres de scène, étage et visibilité des jets ordinaires restent vérifiés. Les zones centrées sur le lanceur mesurent leur rayon depuis son bord, comme leur aperçu client.

Les schémas SQL/session/fiche restent **24/22/10**. Aucun import de fiche ni migration à rejouer. Le verrou accepte exclusivement **3.7.2**, et refuse notamment **3.7.1** et **3.7.3**. Les preuves de déploiement et de distribution Windows sont distinctes.

# Backend 0.18.45 — client exact 3.7.1

Build `client-3-7-1-temps-assistant-valse-20261018-1`. Cette version ajoute au moteur publié en 0.18.44 le passage de tours hors combat, les projections nécessaires à son annonce, les liaisons d’objets proposées par l’assistant et la restriction configurable d’une seule arme par frappe répartie. Les anciens scénarios continuent à accepter les sets quand `allowWeaponSets` est absent ou vrai ; la valeur fausse contrôle le plan puis l’équipement courant avant chaque frappe, sans modifier les coûts, l’identité des armes ou les ressources des clones.

Le schéma SQL reste **24**, les schémas de session et de fiche restent **22** et **10**. Cette livraison ne rejoue pas la migration d’inventaire et d’Esprit déjà appliquée en 3.7.0. L’activation de la restriction sur Valse tumultueuse est une modification ciblée des seules étapes concernées de la fiche et du clone indépendant ; ses preuves d’application sont distinctes du code et du déploiement. Le verrou candidat accepte exclusivement **3.7.1** et refuse notamment **3.7.0** et **3.7.2**. Les résultats des contrôles, la mise en service et les écritures de données sont consignés séparément.

## Publication précédente : backend 0.18.44 — client exact 3.7.0

Build client-3-7-0-inventaire-esprit-20261018-1. Statistique Esprit indépendante de Social, migration transactionnelle SQL 24 des fiches et des unités, équipements par exemplaire, sets et budget de mains, enchantement lié à une arme, attaques multiples et cercles de créatures. Les coûts de fatigue dépassant 150 sont refusés avant toute mutation. Les commandes conservent les droits, révisions et reçus persistants. La migration refuse les schémas futurs, sauvegarde les documents bruts et ne réécrit pas les stocks ni les résultats historiques. Le client exact attendu est 3.7.0. Les preuves de CI, migration de données et déploiement sont distinctes.

# Backend 0.18.43 — client exact 3.6.3

Build client-3-6-3-competences-portees-20261018-1. Autorité des compétences, unités indépendantes, effets temporaires, consommables, attaques multiples, distances depuis les bords et contacts pendant les déplacements. Aucun changement de schéma SQL. Le verrou candidat exige 3.6.3. Les preuves externes établissent séparément CI et déploiement.

# Backend 0.18.42 — client exact 3.6.2

Build client-3-6-2-morale-items-fog-20261016-1. Projections du moral, PV privés des objets, bibliothèque de modèles, enchaînements critiques configurables, lueurs sans dévoilement et activation du brouillard sans remplissage automatique. Aucun changement de schéma SQL. La connexion exige la version 3.6.2. Les preuves externes établissent séparément CI et déploiement.

## Historique

# Backend 0.18.41 — client exact 3.6.1

Build `client-3-6-1-table-tokens-passages-comfort-20261016-1`. Commandes atomiques de jetons communs et de déplacement d’objets posés, frappes rémanentes, bonus temporaires, Jokers publics et passages respectant murs, brouillard et bloqueurs. Aucun changement de schéma SQL. Les anciens clients sont refusés ; seule la 3.6.1 franchit le verrou de connexion. Les preuves externes établissent séparément CI et déploiement.

## Historique

# Préparation locale backend 0.18.40 — client exact 3.6.0

Build candidat `client-3-6-0-map-tools-objects-groups-candidate-20261015-1`. Brouillard opaque à la ligne de vue, lumières visibles de loin uniquement en ligne libre, transport des lumières entre scènes, placement sans répulsion par un pion caché, groupes de scènes et de bestiaire, passages masquables et objets illustrés avec droits de lecture, ramassage, transfert et destruction. Les commandes conservent les exemplaires, reçus, révisions et droits effectifs ; aucune migration SQL ni donnée réelle n’est modifiée. Aucun push, déploiement ou basculement public n’a été effectué pour ce candidat.

# Candidat local backend 0.18.39 — unités et passages, client exact 3.5.11

Build `client-3-5-11-unit-devices-passages-20261015-1`. Les ressources, stocks, armes et dispositifs suivent leur unité effective, y compris les clones indépendants. Seuls les nouveaux clones copient les exemplaires en inventaire, dans la transaction de création. Une station ou un lanceur est un objet unique, récupérable, transférable et déposable ; son propriétaire courant et son unité créatrice ont des rôles distincts. Le partage de projection respecte les droits et la visibilité.

Les commandes de passages gèrent deux extrémités identifiées par scène et identifiant, leur liaison réversible et le transfert du pion à une place libre près de la destination. Les commandes sont transactionnelles et idempotentes, vérifient tour, proximité, murs, visibilité et états de mouvement, et ne changent pas la scène diffusée. La flamme est conservée par la normalisation ; les déplacements peuvent garder un petit espace sans traverser un mur ou une zone invisible. Schémas 22/9/23 et fiches réelles inchangés. Ce candidat est préparé localement, sans push ni déploiement ; sa future activation imposera le client exact 3.5.11 et une reconnexion.

# Candidat local backend 0.18.38 — dispositifs et bouclier, client exact 3.5.10

Build `client-3-5-10-device-tokens-shield-20261014-1`. Les commandes autoritaires permettent de replier et reposer une station ou un lanceur déjà payé, de changer l’image d’un exemplaire et de poser ou porter un bouclier sans relancer son activation ni sa canalisation. Chaque changement conserve les ressources, les reçus et les révisions ; les droits du créateur ou du porteur actuel d’une bombe restent vérifiés. La manipulation et la reprise respectent la portée, les murs et la vue du joueur. Un bouclier posé garde son centre pour les projectiles ; porté, il suit le personnage. Les règles de projectile protègent alliés et ennemis, avec les exclusions de contact et de bout portant.

L’avancement de plusieurs dispositifs d’un même lanceur détache la référence PHP précédente avant de la réutiliser : sa fiche et ses PV restent conservés. Les schémas de données 22/9/23 et les baux SSE courts sont inchangés. Toutes les recettes utilisent des données fictives isolées. Ce candidat est préparé localement ; aucun push ni déploiement ne sont acquis. Le propriétaire garde le push pour le lendemain et le téléversement Store. Le basculement OVH doit suivre la qualification du nouveau client : le verrou exact 3.5.10 invalidera les anciennes sessions lors de son déploiement, pas lors de ce travail local.

# Candidat backend 0.18.37 — baux temps réel courts, client exact 3.5.9

Build `client-3-5-9-token-sync-sse-budget-20261013-1`, client exact **3.5.9**. Les baux SSE PHP sont plafonnés à 750 ms d’attente ; le relais Node conserve son abonnement visible et rouvre le flux avec le dernier curseur. L’authentification et le renouvellement de présence sont effectués au début de chaque bail. Cette rotation libère les processus FastCGI entre les lectures et les écritures ordinaires, au prix de davantage d’ouvertures de requêtes. Le test contrôlé avec un seul processus PHP isole une attente de 21 secondes avant correction et inférieure à une seconde après ; ce test ne prouve pas la taille ni la saturation de l’hébergement OVH réel. Les schémas, fiches, reçus, agrégats et règles de jeu sont inchangés. Le push du candidat ne prouve pas son déploiement.

# Candidat backend 0.18.36 — stocks liés et RAZ globale de Chance

Build `client-3-5-8-inventory-luck-reset-20261012-1`, client exact **3.5.8**, contrat de session **22** et schéma MySQL **23** inchangé. La commande native `luck.reset` exige les droits MJ permanents et le mode MJ effectif. Elle remet toutes les fiches existantes à 50, vide les agrégats de Chance et conserve les résultats déjà résolus, reçus et autres données. Un reçu durable empêche le rejeu d'effacer des jets ultérieurs. Le premier nouveau d100 éligible commence la moyenne avec sa seule face brute. Le verrou de l'horloge SQL sérialise RAZ et jets concurrents ; l'historique transactionnel conserve l'image précédente de l'agrégat. Aucun bouton n'est exécuté sur la partie réelle pendant la recette.

Les modèles des bombes sont réutilisés par créateur et compétence. Les stocks de munitions gardent leur lien lors d'une consommation ou du dernier transfert/dépôt. Les joueurs ne reçoivent une ligne à zéro que pour un stock lié réellement acquis ou créé avec validation ; une référence inventée ne donne pas accès à un modèle privé. Les lettres et livres continuent de suivre leur exemplaire et leur propriétaire courant. Le correctif de lecture des anciens contrats de session de la 0.18.35 est conservé. Le push du candidat ne prouve pas sa mise en production.

# Candidat backend 0.18.35 — connexion des sessions historiques, client exact 3.5.7

Build `client-3-5-7-domain-read-contract-20261012-1`. Une session déjà initialisée pouvait garder le numéro de contrat de sa dernière écriture, notamment 19 pour la 3.5.6. La lecture des documents annonçait alors ce numéro au client 3.5.7, qui attend le contrat 21 et refusait l'ouverture après authentification. La réponse annonce désormais le contrat pris en charge par le serveur, comme la lecture d'état complet. L'horloge persistée, les fiches, lores, objets et révisions restent inchangés lors de cette lecture. Les schémas futurs sont toujours refusés avant toute écriture. La recette MariaDB couvre les contrats historiques 12, 19 et 20, le contrat courant, les lectures complètes, les deltas vides et les sélections de documents. Le schéma MySQL 23 et le paquet Windows 3.5.7 sont inchangés ; seule la version exacte 3.5.7 reste autorisée. Le push ne prouve pas le déploiement OVH.

# Backend 0.18.34 — capacités de Leihr, client exact 3.5.7

Build `client-3-5-7-leihr-mechanics-draft-20261012-1`. Infusions, station rechargeable, lanceur partagé, bombes à fabrication validée, dôme mobile et rayon à consentements individuels sont gérés par les commandes serveur et les reçus persistants. La production a été vérifiée le 12 octobre avec le verrou exact 3.5.7. Le correctif 0.18.35 ci-dessus répare la lecture initiale des sessions déjà enregistrées ; il ne remplace aucune fiche et n'exige pas un nouveau paquet Windows.

# Backend 0.18.33 — import des fiches historiques, client exact 3.5.6

Build `client-3-5-6-lore-import-preservation-20261006-2`. Le contrôle de conservation des champs compare désormais la fiche qui sera réellement enregistrée à sa sauvegarde, avec leurs types exacts. Les valeurs par défaut ajoutées par le validateur ne bloquent plus l’import et ne sont pas enregistrées à cette occasion. La recette SQL couvre les fiches sans portée, vision nocturne ni maximum de fatigue explicites, avec rollback, concurrence et conservation des éditions suivantes. Une santé en échec distingue la base et l’étape de maintenance sans exposer de fiche, compte ou détail d’exception. Application 3.5.6, schémas et launcher inchangés.

# Backend 0.18.32 — lore des personnages, client exact 3.5.6

Build `client-3-5-6-lore-roll-order-20261006-1`. Le MJ et le propriétaire peuvent conserver un récit complet sur leur fiche. Les imports d’Ada, Inho, Hira, Gohachu, Krael, Killgert et Nedrezar ne modifient que le lore et son horodatage. Les récits du site conservent leurs chapitres, signatures, saisons et la référence vidéo de Krael. Les correspondances exactes sont résolues dans les fiches et comptes actifs, sans création ni réassignation. La table SQL 23 `character_lore_imports` conserve la fiche précédente et sa révision dans la même transaction que l’écriture. Les imports sont idempotents, sérialisés par l’horloge des domaines, et préservent les éditions ultérieures. La santé expose leur résultat sans donnée privée. Les schémas session 19 et fiche 8 et le launcher restent inchangés. Le push ne constitue pas une preuve de déploiement OVH.

# Candidat backend 0.18.31 — frappes multicibles et résultats durables, client exact 3.5.5

Build `client-3-5-5-multitarget-kit-20261004-1`. Chaque frappe répartie libère son reçu après confirmation, conserve son résultat public propre et s'actualise après opposition ou validation MJ. Les lectures enrichissent les anciennes exécutions depuis leurs reçus sans modifier leur révision ni rejouer d'effet. Une frappe automatique configurée n'exige aucune statistique d'attaque inutilisée. Les contrôles d'opposition, de rôle et de concurrence restent autoritaires. Aucun changement de fiche, migration SQL ou réactivation d'ancien déroulé ; schémas MySQL 22, session 19, fiche 8 et workflow 8 conservés.

# Candidat backend 0.18.30 — usages hors combat et journal des frappes, client exact 3.5.4

Build `client-3-5-4-hira-quota-journal-20261003-1`. Le quota « une utilisation par combat » ne bloque plus l’exploration et ne comptabilise pas les usages hors combat sous un identifiant historique. Les séries réutilisent leur jet acquis avec son détail et ses deux essais éventuels, y compris lors d’une reprise d’ancienne exécution. La validation du journal reste stricte. Les exigences des véritables sorts persistants et les droits de contrôle restent inchangés. Schémas MySQL 22, session 19 et workflow 8 conservés. Politique exacte 3.5.4 à appliquer après qualification du paquet Windows.

# Candidat backend 0.18.29 — trajet du Serpent Céleste, client exact 3.5.3

Build `client-3-5-3-serpent-path-weapons-20261002-1`. Une étape de déplacement conserve le trajet accepté par le serveur et limite sa distance cumulée. Le ciblage peut se limiter aux ennemis sur ce trajet. Une série configurée peut infliger ses propres dégâts sans jet de toucher, conserver leur nature magique et ignorer l’armure. Les défenses imposées par étape sont contrôlées côté serveur, notamment l’esquive avec désavantage. Les frappes automatiques ne créent plus de faux jet dans le journal. Les armes conservent leur nom, y compris avec des formules identiques. Schéma MySQL 22 conservé ; aucune purge ou conversion de données. La politique exacte 3.5.3 sera appliquée après qualification et accord pour la nouvelle coupure de clients.

# Candidat backend 0.18.28 — jets révélés et effets, client exact 3.5.2

Build `client-3-5-2-orb-defense-20261001-1`. Le MJ révèle les jets des créatures cachées par une commande autoritaire, sans publier leur seuil ni leur position. Il retire un effet précis. À la fin du combat, les DOT disparaissent et chaque cible vivante conserve un choix durable : dégâts restants cumulés, formule personnalisée ou aucun dégât. Les commandes conservent les autres changements et leurs reçus empêchent toute double application réseau. Les explosions d’orbe ouvrent une défense configurable et dépensent la charge dès le lancement, y compris si la défense réussit. La condition explicite « Aucune défense possible » est imposée par le serveur. Les usages persistants préservent la limite d’activation par repos long. Schéma MySQL **22** conservé, sans conversion ni migration de données. La nouvelle politique admet exclusivement le client **3.5.2** après le basculement.

Les exécutions de compétences existantes sont conservées depuis l’état serveur lors d’une sauvegarde de table. Une copie ancienne ou une révision annoncée par le client ne peut plus rendre des charges dépensées ; seuls les commandes et déclencheurs autorisés avancent le compteur. Les règles de recharge configurées et le cumul des protections sont conservés.

# Candidat backend 0.18.26 — entretien des historiques, client exact 3.5.0

Build `client-3-5-0-history-retention-20260930-1`. Chaque écriture validée fait avancer le nettoyage des historiques dépassant 30 jours, sans tirage aléatoire : suppression des plus anciens en lots de 500 au maximum et verrou de maintenance non bloquant. L'entretien refuse de démarrer dans une transaction métier ; la cadence du nettoyage physique des médias reste indépendante. Un contrat SQL réel vérifie la limite des lots, la frontière des 30 jours, la conservation des documents actuels et des deltas récents, les verrous concurrents et leur libération après erreur. Schéma MySQL **22** et politique exacte **3.5.0** conservés, sans nouveau client Windows. La source et les tests ne constituent pas une preuve de déploiement OVH.

# Livraison précédente 0.18.25 — compétences natives, client exact 3.5.0

Build `client-3-5-0-native-abilities-20260930-2`. Les chaînes se résolvent automatiquement, les dégâts répartis peuvent réutiliser le jet de lancement, et les compteurs réagissent aux blessures ou aux nouveaux états configurés sans gain passif. Les protections peuvent se cumuler et être consommées sur les prochains dégâts ; les quotas par combat sont indépendants du repos. Les exécutions anciennes conservent leur cadence et leurs reçus. Schéma MySQL **22** inchangé. La production 0.18.23 / politique exacte 3.4.21 reste en place jusqu’à l’accord explicite pour la nouvelle coupure.

# Candidat backend 0.18.22 — zones configurables, client exact 3.4.20

Build `client-3-4-20-caster-area-target-filters-20260928-1`. Les dégâts de zone acceptent un centre sur le lanceur et des destinataires configurables : lanceur, alliés, ennemis. Les exclusions s’appliquent côté serveur aux dégâts, états, oppositions et reçus ; les anciennes zones gardent leur réglage implicite. Schéma MySQL **22** inchangé. La politique exacte **3.4.20** attend une décision de basculement depuis 3.4.19 et un contrôle public avant d’être déclarée en production.

# Candidat backend 0.18.21 — conditions composables, client exact 3.4.19

Build `client-3-4-19-composable-condition-chain-20260927-1`. Le serveur valide et évalue les expressions de conditions ET/OU/NON, les ressources et résultats de chaîne, et la cible, l’arme, la statistique et l’opposition fixées pour une série. Le premier jet peut provenir du lancement de la capacité. Schéma MySQL **22** inchangé. La politique candidate exacte **3.4.19** nécessite un déploiement distinct et un contrôle public avant d’être déclarée en production.

# Candidat backend 0.18.20 — audit des attaques, client exact 3.4.18

Build `client-3-4-18-combat-audit-20260927-1`. Oppositions indépendantes et reçus pour les attaques de zone ; reprise des réactions ; dégâts périodiques cumulés avec l’armure actuelle ; expiration des protections en fin de combat. Le schéma MySQL reste à 22.

La production contrôlée le 27 septembre 2026 reste sur **0.18.15**, verrou exact **3.4.13**. Le déploiement de ce candidat couperait ces clients et demande un accord explicite pour ce basculement. Le push source ne constitue pas ce déploiement.

# Candidat backend 0.18.19 — client exact 3.4.17

Build `client-3-4-17-composable-abilities-20260927-1`. Les parades par compétence, les dégâts périodiques au tour de la cible et les protections indépendantes de prochaine attaque sont résolus côté serveur. La politique candidate exacte 3.4.17 aligne cette source sur l’application. Schéma MySQL **22** inchangé. Aucun déploiement du nouveau verrou sur OVH n’est acquis : il refuserait les clients précédemment autorisés et demande une décision propre avant basculement.

# Candidat backend 0.18.18 — état Influencé et défenses, client exact 3.4.16

Build `client-3-4-16-ability-defense-influence-20260927-1`. « Influencé » est normalisé comme état distinct de « Charmé ». Les anciennes étapes de défense des compétences complexes transmettent Avantage/Désavantage au service de dés, conservent les deux tentatives et le résultat retenu ; les oppositions des attaques de base étaient déjà couvertes. Schéma MySQL **22** inchangé. La production vérifiée le 27 septembre autorisait encore exactement 3.4.13 : ne pas déployer la politique candidate 3.4.16 sans accord explicite pour ce changement de verrou. Le push source ne constitue ni déploiement ni distribution Windows.

# Candidat backend 0.18.17 — cinq armes, client exact 3.4.15

Build `client-3-4-15-five-weapons-zero-damage-20260927-1`. Le serveur conserve jusqu’à cinq attaques de base distinctes, même si leurs formules sont égales. Les capacités de dégâts nuls et leurs états sont validés et résolus par le moteur existant. Schéma MySQL **22** inchangé. La production vérifiée le 27 septembre autorisait exactement 3.4.13 ; ne pas déployer la politique exacte 3.4.15 sans accord explicite pour le refus de ce client. Le push du code ne constitue ni un déploiement ni une distribution Windows.

# Candidat backend 0.18.16 — cadrage Stream, client exact 3.4.14

Build `client-3-4-14-stream-fit-20260927-1`. La source Stream du client 3.4.14 cadre la carte entière sans reprendre le zoom historique de la scène. Le moteur accepte une vigilance unique par cible, un plan de frappes vérifié, puis attend la résolution des parades avant un seul compte rendu de dés concis. Aucun changement de schéma ou de données : MySQL reste à **22**. La production vérifiée le 26 septembre autorisait exactement 3.4.13 ; ne pas déployer la politique exacte 3.4.14 sans accord explicite pour refuser ce client. Le push du code ne constitue ni un déploiement ni une distribution Windows.

# Candidat backend 0.18.15 — marqueurs et compteur configurable, client exact 3.4.13

Build `client-3-4-13-modular-ability-markers-20260926-2`. Les marqueurs posés sont projetés depuis les compétences actives sans entrer dans les unités ni dans l’initiative. Le compteur peut gagner sur perte de PV avec un état facultatif. Les protections en attente s’arrêtent avec la compétence. Schéma MySQL **22** inchangé. La production précédemment vérifiée autorisait 3.4.11 : ne pas déployer la politique exacte 3.4.13 sans accord explicite pour le refus des clients antérieurs. Le push du code ne constitue pas un déploiement.

## Candidat historique backend 0.18.14 — ciblage, pings et fatigue, client exact 3.4.12

Build `client-3-4-12-targeted-complex-fatigue-20260926-4`. Les sélections peuvent imposer une portée en cases vérifiée par le serveur et préparent les cibles de la prochaine étape. Les usages configurés des compteurs persistants appliquent des dégâts ou une réduction sur la prochaine attaque, sans rejouer l’activation. L’assistant détaille la raison des refus de brouillon. Schéma MySQL **22** inchangé. La production précédemment vérifiée autorisait 3.4.11 ; ne pas déployer le verrou 3.4.12 avant l’accord explicite pour ce refus. Le push ne constitue ni déploiement OVH ni distribution Windows.

# Candidat backend 0.18.13 — perception facultative, client exact 3.4.11

Build `client-3-4-11-configurable-complex-rules-20260926-1`. Les frappes réparties proposent désormais une vigilance facultative ; les étapes sans ce réglage gardent leur comportement antérieur. Le saignement n'alimente un compteur que si ce déclencheur a été choisi ; le gain manuel reste la valeur par défaut. Schéma MySQL **22** inchangé. La production observée avant ce candidat demeure sur 0.18.12 avec client exact 3.4.10 : ne pas déployer le verrou 3.4.11 sans accord explicite pour le refus des clients 3.4.10 encore utilisés. Le push de ce candidat ne constitue ni déploiement OVH ni distribution Windows.

# Candidat backend 0.18.12 — compétences complexes et effets persistants, client exact 3.4.10

Build `client-3-4-10-complex-attacks-20260926-1`. Attaques en chaîne et frappes réparties confirmées par les reçus du combat, opposition vérifiée par cible, charges de saignement gagnées sur perte effective de PV à portée, une utilisation par tour et arrêt manuel du sort persistant. Schéma MySQL **22** inchangé. Politique candidate exacte 3.4.10 : ne pas déployer sur la production 3.4.8 sans basculement vérifié de la distribution Windows et de la politique.

# Candidat backend 0.18.11 — ombre des murs, client exact 3.4.9

Build `client-3-4-9-wall-shadow-vision-edge-20260926-1`. La projection Joueur et Stream distingue le mur de la brume décorative pour garder le noir derrière l'obstacle ; les mouvements tolèrent seulement une très légère bordure du pion hors vision, sans tolérance pour les murs ou le brouillard peint. Schéma MySQL **22** inchangé. Politique candidate exacte 3.4.9 : la production précédemment contrôlée sert encore 0.18.10 et le verrou 3.4.8. Qualification, déploiement et distribution Windows exigent leurs preuves propres.

# Candidat backend 0.18.10 — verrou client 3.4.8

Build `client-3-4-8-translucent-fog-vision-20260926-1`. Seule la version 3.4.8 franchit le verrou (`exactVersion=true`) ; 3.4.7 reçoit `426`. Le code de jeu et le schéma MySQL **22** restent inchangés. Le nouveau MSIX porte le brouillard translucide avec vision dynamique ; qualification CI, déploiement OVH et distribution Windows exigent leurs preuves propres.

# Candidat backend 0.18.9 — verrou client 3.4.7

Build `client-3-4-7-stream-fog-mounts-20260926-1`. Seule la version 3.4.7 franchit le verrou (`exactVersion=true`) ; 3.4.6 reçoit `426`. Le code de jeu et le schéma MySQL **22** restent inchangés. Le nouveau MSIX contient les correctifs du rendu Stream et du brouillard ; son build, le déploiement et la publication Store demandent des preuves distinctes.

# Backend 0.18.8 — verrou client 3.4.6

Build `client-3-4-6-exact-policy-20260926-1`. À la demande du propriétaire, seule la version 3.4.6 franchit le verrou (`exactVersion=true`) ; 3.4.2 à 3.4.5 reçoivent `426`. Le code de jeu et le schéma MySQL **22** restent identiques à 0.18.7. La publication Store et l'installation Windows demandent leurs preuves distinctes.

# Backend 0.18.7 — montures, repos et visibilité des jets

Build `client-3-4-6-mounts-rest-fog-combat-20260925-1`. Politique `[3.4.2, 3.4.3, 3.4.4, 3.4.5, 3.4.6]` ; 3.4.6 annoncée. Montures à plusieurs cavaliers avec droits côté serveur, repos annoncé aux clients, jets de PV consignés et confidentialité des jets de créature selon leur visibilité. Schéma MySQL **22** inchangé. Ce backend a été observé en production avant le verrou exact.

# Candidat backend 0.18.6 — sons partagés et attaques de base

Build `client-3-4-5-shared-ability-audio-weapon-effects-20260925-1`. Politique candidate `[3.4.2, 3.4.3, 3.4.4, 3.4.5]` ; 3.4.5 annoncée. Une compétence réussie publie un événement sonore éphémère aux clients de la scène, et une compétence complexe émet cet événement à sa dernière étape. Un lancer secret du MJ reste privé. Les attaques de base conservent leurs états (par exemple Empoisonné) et les appliquent seulement sur touche confirmée. Schéma MySQL **22** inchangé. Candidat non déployé ; la dernière production observée reste 0.18.4.

# Candidat backend 0.18.5 — compétences complexes et états

Build `client-3-4-4-complex-ability-conditions-20260925-1`. Politique candidate explicite `[3.4.2, 3.4.3, 3.4.4]` avec 3.4.4 annoncée. Échec amoindri sur jet de lancement complexe, et états appliqués aux effets non offensifs selon leur cible. Les explosions d’orbe ouvrent une défense configurable et dépensent la charge dès le lancement, y compris si la défense réussit. La condition explicite « Aucune défense possible » est imposée par le serveur. Les usages persistants préservent la limite d’activation par repos long. Schéma MySQL **22** conservé, aucune migration. Au contrôle public du 25 septembre, la production servait 0.18.4 et acceptait 3.4.2/3.4.3 ; ce candidat 0.18.5 n’a pas été déployé. Aucun MSIX 3.4.4 n’a été publié.

# Candidat backend 0.18.4 — corrections de jeu et compatibilité 3.4.2

Build `client-3-4-3-combat-fixes-20260925-1`. Les clients **3.4.2 et 3.4.3** sont les deux seules versions autorisées, 3.4.3 étant annoncée. Fatigue calculée à partir de 50 points absolus, critique à 10 % de PV inclus, niveaux de moral protégés pour le Joueur, attaque par compétence d'arme choisie au lancement, prise de lumière jusqu'à deux cases. Les explosions d’orbe ouvrent une défense configurable et dépensent la charge dès le lancement, y compris si la défense réussit. La condition explicite « Aucune défense possible » est imposée par le serveur. Les usages persistants préservent la limite d’activation par repos long. Schéma MySQL **22** conservé. Candidat non attesté en production : l'observation publique du 24 septembre à 23:22 UTC portait sur backend **0.18.3**, build 3.4.2 et politique exacte `[3.4.2]`.

# Candidat backend 0.18.3 — audit de fiabilité

Client exact **3.4.2**, build `client-3-4-2-reliability-audit-20260924-1`. Correctifs de combat, confidentialité, médias, idempotence et refus des schémas futurs. Les explosions d’orbe ouvrent une défense configurable et dépensent la charge dès le lancement, y compris si la défense réussit. La condition explicite « Aucune défense possible » est imposée par le serveur. Les usages persistants préservent la limite d’activation par repos long. Schéma MySQL **22** conservé. Déployé seul sur OVH le 24 septembre ; le contrôle public à 23:22 UTC a confirmé version et build, sans prouver le SHA Git exact. La distribution du client est restée suspendue.

# Backend OVH — Régie du Seuil 0.18.2

Client exact **3.4.1**, build `client-3-4-1-scenes-fatigue-lights-20260924-1`. Le MJ joue et lance des dés sur sa scène de travail sans la diffuser ; les jets de scène non publiée restent secrets. Le joueur périmé est invité à actualiser sa carte sans relancer son attaque. La fatigue au-delà de la moitié de sa jauge diminue le seuil d'une statistique de 1 ; le serveur inscrit le dé brut, le seuil et la jauge dans les résultats autorisés. Schéma MySQL **22** inchangé, sans migration ; politique de session exacte `[3.4.1]`.

## Version précédente 0.18.1

Client exact **3.4.0**, build `client-3-4-0-assistant-help-hotfix-20260924-1`. L'aide générale sans personnage fonctionne avec le corps de requête déjà émis par les applications MJ et Joueur 3.4.0 ; les demandes liées à une fiche conservent le contrôle d'accès. Schéma MySQL **22** inchangé, sans migration ; politique de session exacte `[3.4.0]`. Le contrat PHP vérifie les deux cas et la réparation liée à une fiche.

## Livraison précédente conservée : 0.18.0

L'assistant répond aux demandes d'aide générale et peut valider un brouillon classique ou complexe lié à une fiche ; ses références d'invocation et de métamorphose restent bornées aux données autorisées de la fiche. Le son bref est préservé lors d'une réparation et accepté pour toutes les capacités lançables. Schéma MySQL **22** : ajout du statut `answer` aux messages d'assistance ; politiques de session strictes `[3.4.0]`.

## Livraison précédente conservée : 0.17.6

Client exact **3.3.11**, build `client-3-3-11-independent-revision-audit-candidate-20260924-1`. La politique accompagne le rattrapage indépendant des révisions dans les clients MJ et Joueur. Le backend métier, ses transactions, ses projections, ses droits et ses diagnostics restent inchangés. MySQL reste en version **21**, sans migration.

## Livraison précédente conservée : 0.17.5

Client exact **3.3.10**, build `client-3-3-10-ruler-mj-sync-candidate-20260923-1`. Politique alignée sur la règle Joueur masquée après glissement et le signalement de l'envoi MJ. Les règles métier et diagnostics privés restent acquis. MySQL reste en version **21**, sans migration.

## Livraison précédente conservée : 0.17.2

Client exact **3.3.7**, build `client-3-3-7-sync-anomaly-diagnostics-candidate-20260922-1`. Mise à jour de la politique de connexion pour la capture privée des anomalies de synchronisation du client. Le collecteur central et ses droits ne changent pas ; les événements ajoutés par l’application ont des codes et messages techniques fixes. Aucune migration ni changement de schéma : MySQL reste en version **21**. Le backend 0.17.1 et ses corrections de jeu sont conservés ci-dessous.

## Livraison précédente conservée : 0.17.1

Client exact **3.3.6**, build `client-3-3-6-live-map-sync-candidate-20260922-1`. Mise à jour de la politique de connexion pour les corrections des mouvements et menus. Le lancement des capacités accepte une fatigue supérieure au maximum et applique le malus de statistique strictement au-delà de la moitié du maximum. Les capacités rechargées par repos acceptent 1 à 100 utilisations réussies ; une réutilisation au cours du même tour reste permise si l’option est activée et le repos redevient obligatoire après ce tour quand le plafond est atteint. Repos court ou long libère le compteur par suppression ciblée du minuteur. Aucun changement de schéma ni de migration ; MySQL reste en version **21**. Le backend 0.17.0 et son historique sont conservés ci-dessous.

## Livraison précédente conservée : 0.17.0

Client exact **3.3.5**, build `client-3-3-5-ability-assistant-conditions-sounds-candidate-20260922-1`. Cette livraison ajoute les conditions autoritaires des compétences complexes et l’assistant textuel de création ou de réparation. L’assistant utilise exclusivement la file du Compte de la Régie, produit une proposition que le joueur ou le MJ doit appliquer explicitement et ne reçoit aucun outil d’image, shell, réseau ou connecteur. Une fonction comprise mais absente du moteur crée automatiquement un rapport structuré, dédupliqué et visible seulement par le propriétaire Innota de la Régie ; un joueur peut aussi signaler manuellement une compétence défectueuse.

Une compétence complexe peut référencer un son terminal privé MP3 ou WAV. L’application puis le backend contrôlent réellement sa signature, sa taille maximale de **500 Ko (512 000 octets)** et sa durée maximale de **5 secondes**. Le backend atteste l’actif en base et refuse toute référence ou métadonnée forgée ; le son est figé avec l’exécution et n’est émis qu’après la transition autoritaire vers `completed`, jamais après `cancelled`. Le schéma réserve `visual.kind = none` pour une future animation sans activer, générer ni accepter aucun effet visuel dans ce candidat.

Les conditions couvrent PV et mana bruts ou en pourcentage, état de santé, fatigue, effets, statistique, nombre de cibles, réussites et dernier jet, choix et charges, avec agrégations et branchements uniquement vers l’avant. « Critique » reste strictement inférieur à 10 % de PV ; « 50 % ou moins » inclut exactement 50 %. Les valeurs tactiques exactes d’un adversaire non partagé ne peuvent pas être interrogées par un joueur. Les schémas passent à session **19**, fiche **8** et MySQL **21** ; domaines **1** reste inchangé. Les migrations historiques, données existantes, révisions et reçus sont conservés, et les schémas futurs restent refusés.

Qualification locale du candidat 0.17.0 : tests Node **49/49**. La syntaxe et les contrats PHP natifs restent des barrières obligatoires du workflow avant tout déploiement.

Activation OVH non acquise par la seule source. Après basculement, la matrice attendue est production précédente 3.3.4 / candidate 3.3.5 / future 3.3.6 / absente / malformée → 426 / 401 / 426 / 426 / 426. Le 401 exact ne prouve que le franchissement de la politique sans authentification.

## Historique 0.16.4

Client exact 3.3.4, build `client-3-3-4-gameplay-tools-candidate-20260921-1`. Cette livraison ajoute l’autorité persistante des compétences complexes, les repos sélectifs et le contrat « Échec amoindri » des compétences classiques : un jet de lancement raté conserve les coûts, ne résout aucun effet et crée exactement un round de recharge sans contour par « réutilisable dans le tour ». Les ordres/masquages temporaires audio et les lumières restent bornés par les domaines existants. Schéma MySQL 20 inchangé ; aucune donnée ni configuration privée n’est exportée.

Activation OVH non acquise par la seule source. Après basculement, la matrice attendue est production précédente 3.3.3 / candidate 3.3.4 / future 3.3.5 / absente / malformée → 426 / 401 / 426 / 426 / 426. Le 401 exact ne prouve que le franchissement de la politique sans authentification.

## Candidat antérieur conservé

# Backend OVH — Régie du Seuil 0.16.3

Client exact 3.3.3, build `client-3-3-3-private-diagnostics-coverage-candidate-20260921-1`. Collecte privée renforcée : schéma fermé, quotas, attribution serveur et journal PHP indépendant de MySQL, dans la configuration privée sœur de `regie`. Aucun nouveau schéma, export SQL ou changement des règles de jeu. Voir [docs/diagnostics-prives.md](docs/diagnostics-prives.md).

Activation OVH non acquise : cette source n’est pas une preuve de déploiement. Matrice après basculement : ancienne production 3.3.1 / candidate 3.3.3 / future 3.3.4 / absente / malformée → 426 / 401 / 426 / 426 / 426. 3.3.2 n’a pas été déployée.

## Candidat antérieur conservé

# Backend OVH — Régie du Seuil 0.16.2

Client 3.3.2 uniquement, build `client-3-3-2-modular-boundaries-equivalence-candidate-20260921-1`. Schémas session 17, fiche 6 et base 20 inchangés. Activation OVH non acquise par ce dépôt : elle exige son contrôle distinct. Ce candidat fait avancer l’autorité de génération et la politique cliente exacte pour accompagner la séparation modulaire du client et ses contrôles d’équivalence 3.3.1 ; les règles serveur, les droits effectifs, les données et les migrations restent inchangés.

Matrice attendue : 3.2.20 / 3.3.1 / 3.3.2 / 3.3.3 / absente / mal formée = 426 / 426 / 401 / 426 / 426 / 426. Le 401 exact signifie seulement que la requête sans authentification a franchi la politique de version.

## Historique conservé

# Backend OVH — Régie du Seuil 0.15.20

Le candidat 0.15.20 accompagne le client 3.2.20 et le build `client-3-2-20-roll-eligibility-vision-folders-candidate-20260912-1`. Cette montée d’autorité reprend sans changement métier la logique qualifiée en 0.15.19. Une capacité avec jet de lancement conserve séparément `castRoll` et `effectRoll`, expose la liste ordonnée `rolls` tout en gardant le champ historique `roll`, et restitue exactement ce faisceau lors d’une reprise dédupliquée. Le journal privé, les actions MJ/Joueur et Discord montrent chaque jet public une seule fois, avec les deux tentatives d’avantage ou de désavantage et la tentative ignorée. Seuls les vrais jets de statistique et Chance acceptent ces modes et les critiques : l’avantage retient le plus petit d100 brut et le désavantage le plus grand. Touché, initiative, dégâts, soins, effets et jets libres restent normaux et ne produisent aucun critique. Les attaques conservent le même contrat, sans publier les dégâts présumés ni les seuils privés des créatures.

Les jets depuis un pion joueur relisent la fiche autoritative avant d’utiliser son nom, ses statistiques ou ses formules. Les libellés de dégâts et de jets personnalisés ne varient plus selon le rôle. Les sous-objets `attack.hit` et `attack.opposition` conservent le total, le mode, l’index retenu et chaque tentative pour le journal et Discord. Le calque santé dédié possède une largeur réelle bornée à 180 px, avec un minimum contractuel de 155 px, au lieu de remplir une source jusqu’à 360 px.

Le backend 0.15.17 a été publié au commit `c9b3a25733a765145de9a5e02de47e5353bd00ef`, mais son workflow `34690687493` a échoué sur un contrat PHP. Il reste une pièce historique immuable et n’a jamais été déployé ; la 0.15.18 le remplace sans réécriture.

Les créations de fiches et minuteurs, les clones, les jets ordinaires ou tactiques, les ajustements de ressources et les conversations/générations du Studio disposent maintenant de reçus persistants. Une reprise avec la même référence et la même requête restitue le premier résultat sans nouvelle mutation, nouveau dé, nouvelle dépense, nouvelle activité ni second envoi Discord ; une référence réutilisée pour une requête différente répond `409`. L’absence de référence reste temporairement acceptée pour le client 3.2.14 encore en production jusqu’au basculement.

La reprise de propriété historique est fermée sur les identités explicitement déclarées. Aucun compte, personnage ou token n’est attribué par simple égalité de nom ; une ambiguïté ne modifie rien et reste diagnostiquable. Les présences sans fiche, les préférences et les entrées de roster valides ne sont plus supprimées par une lecture de santé ou d’état. Un minuteur ne peut plus être réutilisé avant son tour de disponibilité.

L’autorité de version backend est monotone en base : une instance plus ancienne ou une version candidate non canonique répond `503 stale_backend_instance` avant de servir les routes protégées et ne peut jamais rabattre la génération courante. Le contrôle est répété sous verrou avant toute initialisation ou progression.

Qualification locale du candidat 0.15.20 : tests Node **48/48**. La syntaxe et les contrats PHP natifs restent des barrières obligatoires du workflow avant tout déploiement.

Le candidat 0.15.16 accompagne le client 3.2.16 et le build `client-3-2-16-roll-vision-stream-candidate-20260912-1`. Il journalise désormais chaque `token.roll` de capacité avec la même entrée canonique `roll` pour le MJ et le Joueur, en plus de l’action `ability`, sans doubler les autres jets tactiques MJ ni les reprises dédupliquées. Un ancien jet dont `characterName` est vide reprend aussi `rollerName`, comme le client.

Le candidat 0.15.15 accompagne le client 3.2.15 et le build `client-3-2-15-roll-vision-stream-candidate-20260912-1`. Les jets MJ et Joueur partagent désormais la même présentation : personnage, type et mode, formule et total de chaque tentative, marque explicite du jet ignoré, puis verdict lorsqu’il existe. Discord suit ce format sans publier les décompositions, seuils ni informations tactiques privées.

Les calques Stream individuels ont une largeur divisée par deux. Ils affichent le nom au-dessus, deux fois plus grand, dans la couleur de la fiche avec contour noir, puis les PV, le mana lorsqu’il existe et l’état automatique de santé. L’URL-capacité ne publie aucune condition ordinaire ni donnée privée supplémentaire.

Le candidat 0.15.14 appliquait encore un comportement historique erroné : il exécutait deux fois la formule complète sous Avantage ou Désavantage, puis retenait respectivement le total le plus élevé ou le plus faible. Ce passage ne décrit plus la règle active. Depuis la 0.15.19, seuls les vrais jets de statistique et Chance acceptent ces modes et les critiques ; l’avantage conserve le plus petit d100 brut et le désavantage le plus grand. Le détail des deux tirages et de leurs dés reste disponible dans la Régie MJ. Les notifications Discord sont volontairement réduites à trois lignes — nom, type de jet et résultat retenu — sans icône de dé, décomposition, seuil ni verdict.

Le candidat 0.15.13 conserve le domaine autoritatif `luck`, initialisé par la migration MySQL 19. Pour chaque personnage, il conserve uniquement un compteur et le total des faces brutes de d100 retenues. Seuls les jets effectués en mode Joueur par le propriétaire sont pris en compte ; les d100 de dégâts et tous les jets MJ sont exclus. Un avantage ou désavantage ne compte donc qu’une action et les modificateurs ne changent jamais la face cumulée.

Le domaine est projeté en lecture seule : chaque joueur ne reçoit que ses propres personnages, tandis que les MJ voient l’ensemble. Les patches clients et les restaurations d’historique sont refusés ; seules les commandes de dés autoritatives peuvent incrémenter l’agrégat. La suppression d’une fiche enlève son entrée dans la même transaction. Le suivi débute vide avec cette livraison, car le journal visible borné ne permet pas une reconstruction historique exacte.

Cette évolution accompagne le client 3.2.13. Le build candidat est `client-3-2-13-media-targeting-stream-light-candidate-20260911-1`. Elle accepte et arbitre les cibles directionnelles entre tokens du même niveau, efface leurs références devenues invalides, conserve la file de répertoire audio et augmente de 50 % le fondu du champ de vision sans élargir le masque strict. Les identifiants de fiches de métamorphose utilisent la même borne de 180 caractères que les fiches. Les 0.15.10, 0.15.11 et 0.15.12, publiées mais jamais déployées sur OVH, avaient conservé respectivement six empreintes de géométrie, sept empreintes de relais et deux valeurs PHP décrivant encore l’ancien fondu. La 0.15.13 aligne ces trois contrôles sur le rendu JavaScript et rejoue toute la qualification PHP.

La santé et les informations de mise à jour Microsoft Store restent publiques pour tous les launchers, mais seule la version 3.2.20 peut ouvrir une session MJ/Joueur ou accéder aux données. Toute autre version reçoit `426 client_update_required` avec la version 3.2.20 à installer.

Le candidat 0.15.7 renvoie dans chaque accusé de déplacement Joueur la projection autoritaire du niveau déjà engagé : masque de vision et lumières visibles sont donc rafraîchis sans attendre une seconde lecture réseau. Cette projection est reconstruite par les fonctions publiques canoniques après le commit ; elle reste liée à la scène et au niveau demandés, et ne divulgue ni créature, ni lumière, ni statistique privée.

Les contrats 0.15.6 d’environnement et de transport restent inchangés : les lumières valent huit cases par défaut, relaient la vision, peuvent être colorées et confiées à un joueur ou à une créature, puis tombent à leur dernière position lorsque le porteur devient invalide. Le clic droit, le glisser immédiat et les animations de la 3.2.7 sont des surfaces client ; le backend continue d’arbitrer la portée, la propriété, l’idempotence et la position courante.

Cette évolution accompagne le client 3.2.7. Le build candidat est `client-3-2-7-direct-light-interactions-candidate-20260910-1`. La politique de connexion reste une liste fermée : 3.2.4, 3.2.5, 3.2.6 et 3.2.7 sont autorisées, la version annoncée est 3.2.7 et toute autre version reste refusée. Elle retire 3.2.3 et conserve 3.2.5 dans les trois premières valeurs pour les launchers historiques concernés par leur ancien parseur.

Les commandes de groupe peuvent reprendre atomiquement les positions courantes avec `rebasePositions: true`, en conservant les gardes de scène, niveau et carte. Un déplacement indique son niveau de départ : un transfert concurrent ne peut déplacer le pion sur le mauvais étage. Tout mouvement Joueur cherche un trajet dans l’espace strictement visible, avec l’empreinte complète du pion, au plus deux segments et une recherche bornée (65 536 candidats, budget de recherche PHP de 125 ms). Le MJ peut choisir ce trajet assisté selon la vision de son pion ou conserver le placement libre avec destination hors mur.

Les capacités portent trois composantes facultatives (`physical`, `magical`, `ignore`), ou un effet `healing` sans armure, ou `metamorphosis` vers une seconde fiche du même propriétaire. `ability.use` applique le soin avec un reçu ou change la liaison de forme avec une référence comparée avant mutation. La métamorphose conserve les deux fiches et les positions ; le retour est explicite. `token.attack` accepte aussi une attaque `custom`, nommée, avec une statistique choisie ou personnalisée. Les contrôles d’identité, cible et visibilité restent autoritatifs.

Les capacités peuvent préciser `manaCost`, `cooldownRounds` (0 à 999), `castingStatId` et une petite `image` par référence média. `castingStatId: ""` signifie explicitement sans jet ; son absence préserve le fonctionnement antérieur. La tentative vérifie le mana, la disponibilité, puis la caractéristique de la fiche autoritative : un échec consomme seulement le mana, un succès commence la recharge même si une défense adverse gagne ensuite. Sans jet de lancement, une opposition choisie se résout par la seule réussite ou l’échec du défenseur, sans dé d’attaque fictif.

Les recharges emploient les tours globaux `initiative.round` et les minuteurs de la scène. Elles appartiennent à la fiche suivie par les occurrences placées, ou au pion autonome pour un clone. Arrêter le combat fige les tours ; commencer un nouveau combat remet explicitement les minuteurs à zéro dans le flux MJ. Les routes Joueur de modification/suppression manuelle refusent les minuteurs liés aux compétences. `token.roll` préserve les jets simples sans cible, y compris depuis une fiche sans pion, avec les mêmes coûts et contrôles ; ces jets n’appliquent pas de PV. Les reçus bornés dédupliquent succès et échecs avant une nouvelle dépense, y compris après une coupure.

Les copies PHP et leurs SHA historiques restent disponibles pour qualification dans le workflow du dépôt application. La production contrôlée au départ de cette continuation est 0.15.6 ; préparer ou publier ce candidat ne l’aligne pas automatiquement sans déploiement OVH explicite et vérifié.

Les jets tactiques MJ `token.roll` prennent aussi en charge les statistiques, le touché, la chance, les dégâts présumés, les dés personnalisés et les seuils personnalisés. Ils utilisent une référence de tentative obligatoire, un reçu immuable et le contexte de scène/niveau capturé : une reprise ne relance pas le dé. La visibilité choisie public/MJ/en attente est conservée, puis restreinte pour les pions masqués et les monstres privés. Les dégâts présumés restent réservés au MJ, sans événement de dégâts public. Les deux canaux audio Musiques et Ambiances conservent chacun leur booléen `loop` ; un ancien client qui l’omet préserve le choix enregistré, avec les valeurs historiques false/true par défaut.

La projection Joueur conserve maintenant la vision et le brouillard entre les niveaux de la même scène, y compris pour les cartes enregistrées par la 3.2.2. Un niveau sans observateur reste hors vision ; un niveau encore non protégé reçoit un masque complet si le brouillard est actif ailleurs. Les révélations explicitement préparées restent conservées. Le correctif complet de l’interface MJ et du Stream est embarqué dans la 3.2.3.

La **0.15.6 / client annoncé 3.2.6** est la production contrôlée avant cette continuation, build `client-3-2-6-portable-lighting-launcher-candidate-20260909-1`. La 0.15.7 avance directement depuis son main exact `ded0d08da643090ce77cd443abbe91ba1893a290` (arbre `d5b6fea0df8dc65b13974f5956c59b1db5ec028d`), conserve temporairement 3.2.4 à 3.2.6, ajoute **3.2.7** et l’annonce comme version la plus récente.

Le contrôle complémentaire du 8 septembre renforce les frontières de lancement : toutes les capacités, y compris historiques, refusent un pion KO ou mort ; le retour de forme reste gratuit et possible. Un jet de capacité MJ reste privé lorsque son pion est masqué. Les jets ordinaires joueur refusent désormais les champs explicites de scène ou de niveau périmés, tout en conservant le contrat des clients anciens qui omettent ces champs. Les protections existantes contre les doublons/résurrections de fiche, les reçus de mauvais type et les effacements explicites de préférences sont conservées. Aucun de ces contrôles ne déclare la production alignée.

Les sources de lumière restent bornées à 40 par niveau et à une portée de 1 à 40 cases. Les chaînes sont déterministes ; les vues publiques, les attaques et les déplacements utilisent les mêmes autorités. Le MJ peut traverser les murs pendant un placement ; la destination doit rester libre pour toute l’empreinte du pion ou du groupe. Le trajet Joueur reste soumis aux collisions, avec contournement assisté dans les zones strictement visibles. La taille par défaut reste 40. Les schémas session **16**, domaines **1** et fiche **5** restent inchangés ; le schéma MySQL passe à **19** pour le domaine de chance.

Après déploiement OVH, la barrière publique attend **3.2.18 / 3.2.19 / 3.2.20 / 3.2.21 / absente / mal formée = 426 / 426 / 401 / 426 / 426 / 426** tout en exigeant une santé publique accessible sans version cliente. Le 401 prouve seulement que la version courante franchit le verrou avant authentification. Le workflow GitHub avec PHP natif, l’installation Windows, l’écoute audio, Streamlabs et l’ultrawide réel restent des recettes distinctes.

### Historique 0.15.1

La 0.15.1 conserve le niveau avec les coordonnées lors des éditions concurrentes et contrôle l’occupation et les bords pour les groupes. La 3.2.1 associée corrige les scènes neuves et les fermetures de dialogues lors d’une sélection de texte. Son workflow PHP est validé et sa production a été contrôlée avant la continuation.

### Historique 0.15.0

La 0.15.0 accompagne le client **3.2.0**, annoncé comme unique version autorisée. Les schémas session 16, fiche 4, domaines 1 et MySQL 18 sont conservés. La portée `visionDistance` est une statistique individuelle entière de 1 à 40 cases, à 8 par défaut. Une fiche autoritative la propage à ses pions dans toutes les scènes ; un clone ou une invocation garde sa portée propre. L'ancien réglage global ne remplace pas cette statistique. Le masque binaire reste seul arbitre de la visibilité des pions et des actions ; un champ `opacity` en base64url contient un octet par cellule pour assombrir progressivement le décor sur les quatre cases suivantes, sans traverser les murs ni révéler de pions. Le mode Stream de combat applique le POV du pion courant depuis la projection locale du MJ.

La commande MJ atomique `tokens.layers` accepte `{sceneId, targetLayerId, mapRevision, tokens:[{id,x,y,layerId}]}`. Elle fonctionne aussi carte déverrouillée et depuis un autre niveau, sans changer le niveau affiché. Elle vérifie toute la sélection, la révision de carte et les positions de départ, puis cherche des places libres sur le niveau de destination ; l'échec d'un seul pion refuse toute mutation. Un pion déjà à destination conserve ses valeurs. L'accusé contient la révision globale et les révisions de domaines des pions.

Les variations effectives de PV et les dégâts appliqués propagent le même `resourcePulse` à tous les pions synchronisés, avec son identifiant et son âge, en excluant les clones. Les signaux de carte transportent le niveau et leur heure de création ; une requête issue d'une ancienne scène ou d'un ancien niveau est refusée. La projection masque pions, signaux et dés des autres niveaux. La sélection collective des initiatives est filtrée au niveau actif par le client MJ, qui garde ses jets individuels explicites.

L'annonce de cette version dans les sources ne prouve pas un déploiement OVH. Le basculement et la remise du MSIX restent soumis à la qualification de l'artefact et à la matrice publique `ancienne/exacte/future = 426/401/426`. Statut conservé : **livraison incomplète — alerte launcher non recettée**.

### Historique 0.14.13

La 0.14.13 ajoute `tokens.transform` et `token.clone`, réservées au MJ. Un groupe exige une carte verrouillée, le niveau actif, la révision de la carte et les positions de départ de chaque pion ; la transaction calcule toute la formation avant toute écriture. Les murs de destination et le gabarit des pions déterminent les places libres ; un trajet arrêté est replacé au contact accessible du mur. Aucune position n’est écrite si un pion ne trouve pas de place. Les recherches sont bornées à 4 096 positions par tentative.

Les champs additifs `layerId`, `cloneSourceCharacterId` et `cloneSourceTokenId` conservent session 16, fiche 4, domaines 1 et MySQL 18. Les pions sans niveau sont rattachés au niveau précédent avant un changement de carte. Le niveau filtre les pions et leur vision pour les joueurs, l’aperçu et Streamlabs ; les déplacements et attaques entre niveaux sont refusés. Une sauvegarde de fiche, y compris par domaines MJ, propage ses valeurs à tous les pions synchronisés des scènes. Position et niveau restent propres aux scènes. Un clone possède un nouvel identifiant, copie les valeurs autoritatives courantes et conserve ensuite ses propres PV, effets et statistiques.

La 0.14.13 était une préparation de sources sans MSIX, publiée avec `[skip ci]` ; la production restait backend 0.14.12 / client exact 3.1.12. La demande suivante autorise la qualification et le lancement de la 3.2.0.

La 0.14.12 ajoute les effets ordinaires et personnalisés synchronisés entre fiche et tokens, avec deux commandes atomiques accessibles au propriétaire ou au MJ : `token.conditions.update` (`sceneId`, `tokenId`, `condition`, `active`) et `character.conditions.update` (`characterId`, `condition`, `active`). Un ajout/retrait réel produit une entrée privée MJ ; répéter la même demande ne change pas les données et ne double pas l’audit. Une sauvegarde de fiche qui remplace sa liste d’effets doit fournir `conditionsBase` pour une fusion à trois voies ; sans base, une liste différente est refusée afin de préserver les modifications concurrentes.

Les PV peuvent devenir négatifs, avec une borne technique de −1 000 000 000. Une créature meurt sous zéro ; un personnage joueur meurt strictement sous −25 % de ses PV maximum. À zéro et jusqu’à cette limite, il est KO. Les états de santé restent séparés des effets ordinaires ; l’ancien « Mort » manuel est conservé par `healthOverride`, réservé au MJ. Un attaquant KO ou mort ne peut pas attaquer ; une cible KO peut subir une attaque sans jet d’opposition, avec validation explicite MJ hors combat. Les dégâts après réduction sont appliqués intégralement, même au-delà des PV positifs, et seule la perte réellement appliquée devient publique. Les compensations conservent les actions ultérieures.

Les dés transportent seulement leur couleur et celle des chiffres : couleur de la fiche du joueur, apparence normale pour une créature, noir/blanc pour un boss. Chaque événement identifie sa scène, son attaque et son ancre près de l’attaquant. Les jets d’opposition gardent la couleur du défenseur. La projection exige la visibilité des deux pions et masque toujours les dégâts présumés. Les 24 effets classiques sont des marqueurs descriptifs, sans pénalité ou dégât périodique inventé.

La 0.14.13 annonce le MSIX `3.1.13` comme unique version applicative autorisée ; toute version antérieure ou supérieure non annoncée reçoit `426 client_update_required`. Les ajouts restent compatibles avec les schémas session 16, fiche 4, domaines 1 et MySQL 18 : aucune migration SQL 019. Les variations de PV et de mana acceptent une valeur fixe ou une formule de dés positive, tirée côté serveur et protégée pendant 24 h par un reçu lié au compte, dans un registre privé borné à 1 024 entrées et indépendant du journal visible. Chaque variation effective et chaque dégât d’attaque appliqué produit dans le journal privé MJ une opération compensable une seule fois ; `action.undo` applique atomiquement la variation inverse à la fiche et à tous ses tokens synchronisés, conserve les actions ultérieures et inscrit son propre audit. Un MJ peut en outre porter une attaque avec une créature visible non assignée vers un pion joueur visible, sans pouvoir usurper le pion d’un joueur ni frapper une autre créature par ce raccourci.

Les garanties de la 0.14.9 restent actives : `token.attack` revérifie côté serveur contrôleurs, cible, formule, statistique, modificateurs et armure ; les oppositions et reçus longs restent atomiques ; les dégâts hors combat exigent toujours `token.attack.resolve` avec `confirmed=true`. Discord reçoit seulement la perte réellement appliquée, jamais l’armure chiffrée, les dégâts présumés ou les PV restants, et les vues Joueur ne reçoivent ni le journal MJ ni l’armure des adversaires. Le masque de collision autoritaire, la vision avec corps de mur visible, le recul après contact, les masques à 512 cellules, le relais SSE mutualisé et la fusion atomique des domaines restent inchangés.

Chaque nouvelle génération backend ouvre une fenêtre de transfert de trente secondes pour les sessions déjà actives. Leur flux SSE demande au MJ ou au joueur de synchroniser ses données puis de se déconnecter ; après cette fenêtre, les sessions de l’ancienne génération sont supprimées. Une nouvelle connexion reste soumise immédiatement à la version applicative exacte annoncée.

Elle conserve les calques Stream de PV des personnages joueurs ajoutés en 0.12.9 : chaque URL-capacité reste fixe jusqu’à sa régénération manuelle, ne révèle que le nom, les PV, le mana lorsqu’il existe et l’état calculé, et cesse de répondre si la fiche n’est plus un personnage joueur. Elle conserve aussi le jet de **Chance** strictement borné à un unique `1d100` sans modificateur ni avantage/désavantage, les jets propriétaires avec ou sans token, le déplacement hors tour soumis à une autorisation MJ temporaire et la variante visuelle `elite` en cuivre.

Ce dépôt est l’autorité PHP/MySQL de l’application autonome « Xar Tsaroth — Régie du Seuil ». Il est distinct du site public `xar-tsaroth.fr` et se déploie uniquement depuis `https://github.com/Innotastream/regiexar-backend.git`, en HTTPS, sur `main`.

## Autorités

- Microsoft Store : programme Windows et mises à jour ;
- cette API : comptes, sessions, rôles, état partagé, réglages, scènes, fiches, playlists, médias et présences ;
- PC utilisateur : copies de fiches, préférences de chemins, choix graphique et coffre `safeStorage` facultatif.

API publique : `https://regie-xar-tsaroth.fr/api/v1`.

## Contrat 0.7 conservé

Le schéma 007 remplace l’état JSON monolithique par des documents révisionnés :

- `table`, index de scènes et roster ;
- métadonnées, map et initiative par scène ;
- un document par token et par fiche ;
- activité, audio, bibliothèque, Forge et instantané de présentation tactique séparés.

La première requête 0.7 transforme une seule fois l’ancien `application_state` 1.15 en domaines, sous transaction et verrou MySQL. L’ancien `PUT /api/v1/state` répond ensuite `426 domain_client_required` : il ne constitue plus une voie d’écriture.

Routes principales :

- `GET /api/v1/state` : vue complète pour un MJ, vue filtrée et ciblée sur la scène active pour un joueur ; `?since=N` renvoie un non-changement léger sans présence lorsque la révision est déjà connue ;
- `GET|PATCH /api/v1/state/domains` : deltas et écritures MJ avec révision optimiste par document ;
- `GET /api/v1/state/domains/history` et `POST .../history/restore` : historique/restauration administrateur ;
- `POST /api/v1/state/command` : commandes joueur ciblées sans reconstruction de l’état global ;
- `/api/v1/connections`, `/api/v1/events` et `/api/v1/events/stream` : présence et SSE authentifié ;
- `/api/v1/media` : médias privés, diffusion en flux et publication contrôlée ;
- `/api/v1/settings` et `/api/v1/bridge-settings` : réglages et secrets chiffrés ;
- `GET|HEAD /api/v1/integrations/discord` : statut `configuré/activé` sans URL pour une session MJ ; `POST` conserve l’envoi arbitré côté serveur.

## Studio d’images 0.9

Le schéma 008 ajoute :

- une session web limitée au studio, distincte de la session de partie et incapable d’accéder aux scènes, fiches ou réglages ;
- des conversations appartenant à un seul compte MJ ;
- un journal de demandes avec opérations `generate`, `edit` et `regenerate`, qualité `high` demandée (niveau appliqué laissé à Codex), références et états bornés ;
- un catalogue de références nominatives approuvées par l’administrateur ;
- une galerie où chaque MJ ne voit que ses images, tandis que l’administrateur voit l’historique complet ;
- une seule génération active par compte et le classement automatique d’une exécution interrompue après trente minutes.

Le schéma 009 ajoute :

- le choix explicite `local` ou `regie` sur chaque demande ;
- un identifiant de demande unique par MJ pour empêcher un doublon de quota après répétition réseau ;
- une file partagée FIFO, une seule prise active, un bail renouvelé par heartbeat et une seule reprise avant échec explicite ;
- une pause globale initialement active, modifiable uniquement par Innota administrateur ;
- l’annulation d’une demande en attente ou en cours, avec conservation du journal ;
- le transfert transactionnel du média calculé par le worker vers le compte MJ auteur.

Routes principales :

- `/api/v1/image-studio/auth/*` : session web MJ limitée ;
- `/api/v1/image-studio/conversations` et `.../{id}/messages` : conversations et journal ;
- `/api/v1/image-studio/messages/{id}/start|complete|fail` : transitions contrôlées par le processus local ;
- `/api/v1/image-studio/regie/status|access` : état partagé et pause/reprise propriétaire ;
- `/api/v1/image-studio/regie/worker/heartbeat` et `/regie/jobs/*` : présence minimale, prise sérialisée et clôture du worker privé ;
- `/api/v1/image-studio/gallery` et `/api/v1/image-studio/media/{id}` : collection privée filtrée côté serveur ;
- `/api/v1/image-studio/published-media` : inventaire et retrait irréversible des médias publics, réservés à l’administrateur du site ;
- `/api/v1/image-studio/messages/{id}/permanent` : suppression unitaire d’une génération inactive depuis le journal administrateur ;
- `/api/v1/image-studio/references` : catalogue partagé, modifiable uniquement par un administrateur.

« Retirer » masque une entrée au propriétaire sans supprimer l’audit administrateur ni programmer son fichier pour suppression. Un message masqué continue de protéger son média. Seul le site `/studio` propose à Innota les suppressions définitives d’une génération, d’une discussion ou d’un média publié. Un fichier devenu réellement orphelin entre alors dans la rétention média de trente jours ; un usage actif ou une autre référence bloque ou diffère sa suppression. Une image ne devient publique qu’après l’action distincte de publication.

Le heartbeat transporte uniquement le booléen `ready`, un bail aléatoire de processus et, pendant une exécution, la référence de la demande déjà connue du backend, avec la session MJ d’Innota. Le bail n’identifie ni un PC ni un utilisateur : il sert uniquement à clôturer l’ancien processus lors d’un relais et disparaît avec lui. Aucun identifiant matériel, cookie ChatGPT, mot de passe, fichier `auth.json`, jeton Codex ou secret OpenAI n’est accepté ni stocké. Mettre l’accès en pause refuse les nouvelles demandes et les nouvelles prises, mais ne détruit pas le travail déjà lancé.

Chaque écriture modifie uniquement les domaines concernés, incrémente l’horloge globale et conserve l’ancienne valeur dans l’historique. Une collision de révision renvoie `409 domain_revision_conflict`. Les deltas sont conservés sur 2 000 révisions et l’historique trente jours.

Plusieurs MJ utilisent des comptes et sessions distincts. Le verrou transactionnel de l’horloge sérialise brièvement les validations MySQL, puis la révision attendue de chaque document empêche tout écrasement silencieux. Deux modifications de domaines différents sont acceptées indépendamment ; deux modifications du même document déclenchent le rebasage client. La contrainte de session unique s’applique par compte, jamais globalement à tous les MJ.

Les domaines sont bornés avant écriture : profondeur et nombre de nœuds, longueur des chaînes, 256 scènes, 2 000 tokens par scène, 1 000 fiches, 300 minuteurs et collections secondaires limitées. Les nombres, identifiants, textes, booléens, statistiques, difficultés de Touché, capacités et visibilités des tokens et jets sont également validés avant mutation. Une commande qui atteindrait une limite est refusée explicitement sans évincer silencieusement une donnée existante.

## Médias

Les images persistantes sont des références `/media/{id}` ; les `data:image/...` sont refusés dans les domaines. L’audio est reçu et retransmis en flux. Le quota actif par défaut est de 20 Gio ; le plafond physique incluant la rétention est de 25 Gio. Les deux contrôles sont revérifiés sous verrou au moment de l’insertion.

Une suppression retire immédiatement la publication mais conserve le fichier trente jours. Un média encore référencé par l’état courant ou l’historique n’est pas détruit. Une restauration de domaine réactive automatiquement les médias concernés.

## Configuration privée

Le fichier réel reste dans `regie-private/config.php`, à côté de la racine publique `regie/`. Il ne doit jamais entrer dans Git, un build, un journal, un skill ou une conversation.

La 0.7 exige une clé de chiffrement indépendante pour toute nouvelle écriture de secrets :

```php
'security' => [
    'settingsEncryptionKey' => '<32 octets encodés en base64 ou 64 caractères hexadécimaux>',
    'previousSettingsEncryptionKeys' => [],
],
'media' => [
    'maximumTotalBytes' => 20 * 1024 * 1024 * 1024,
    'maximumRetainedBytes' => 25 * 1024 * 1024 * 1024,
],
```

La lecture essaie la clé courante, jusqu’à quatre anciennes clés, puis l’ancien dérivé du mot de passe SQL uniquement pour migrer les valeurs existantes. La prochaine écriture rechiffre avec la clé indépendante. Sans clé indépendante valide, une écriture de réglages est refusée ; aucune nouvelle donnée n’est chiffrée avec le mot de passe SQL.

La politique de connexion est définie exclusivement par `XAR_RELEASE_ALLOWED_CLIENT_VERSIONS` et la version annoncée `XAR_RELEASE_ANNOUNCEMENT_VERSION`, toutes deux reflétées dans le manifeste. Le bloc privé `client` ne peut pas désactiver cette protection. Cette livraison admet exactement `4.2.0`, avec `enforce=true`, `exactVersion=true`, `minimumVersion=4.2.0`, `latestVersion=4.2.0` et `allowedVersions=["4.2.0"]`. Les versions antérieures, futures et suffixées restent refusées pour la connexion.

Le refus de connexion ne bloque jamais la mise à jour : `/api/v1/health` reste public, annonce 4.2.0 et fournit l’identifiant Store. Un ancien launcher peut donc détecter la mise à jour et ouvrir Microsoft Store, mais il ne peut plus se connecter à la Régie avant installation du MSIX courant.

Avant toute remise du MSIX, qualifier l’artefact original, déployer le backend demandé puis vérifier la santé et la matrice `4.1.0 / 4.2.0 / 4.2.1 / absente / mal formée = 426 / 401 / 426 / 426 / 426`. Il reste interdit de remettre un MSIX plus récent que la santé publique. Chaque nouvelle version remplace explicitement cette valeur unique.

## Comptes et sessions

- Argon2id lorsqu’il est disponible, avec repli sur l’algorithme sûr de PHP ;
- un seul jeton de session actif par compte ;
- plusieurs comptes MJ actifs et visibles simultanément dans la présence ;
- transfert demandé à l’ancienne instance avant révocation ;
- lors d’un changement de version backend, transfert de sauvegarde demandé aux sessions actives puis révocation forcée après trente secondes ;
- niveau permanent et mode effectif séparés ;
- un MJ sans `can_administrate` ne peut pas gérer les comptes ;
- le dernier MJ et le dernier administrateur actifs sont protégés.

L’initialisation et la récupération reposent sur des jetons aléatoires, expirants et stockés uniquement sous forme SHA-256. Les pages `/initialisation` et `/recuperation` les lisent depuis le fragment d’URL puis l’effacent immédiatement.

## Déploiement et contrôles

Arborescence publique minimale :

```text
regie/
├── .htaccess
├── index.php
├── initialisation.php
├── recuperation.php
├── confidentialite.html
├── studio.php
└── api/v1/
    ├── index.php
    ├── online.php
    ├── domains.php
    ├── ability-assistant.php
    ├── complex-abilities.php
    └── image-studio.php
```

Avant déploiement : analyse syntaxique de toutes les entrées PHP publiques, tests de contrat statiques, contrôle qu’aucun secret n’est présent, puis vérification publique récente de `/api/v1` et `/api/v1/health`. Une analyse statique réussie ne remplace pas une suite fonctionnelle PHP/MySQL.
# Backend OVH — Régie du Seuil 0.18.0

Client exact **3.4.0**, build `client-3-4-0-assistant-manual-save-sounds-candidate-20260924-1`. Le schéma **22** ajoute le statut de réponse générale à l'assistant. Les conversations d'aide liées au compte fonctionnent sans personnage ; les propositions de compétences restent liées à une fiche autorisée. Les capacités classiques conservent et valident leur son, qui est renvoyé après le lancement réussi confirmé. Politique d'accès exacte `[3.4.0]`. Voir les notes [3.4.0](../../02-APPLICATION/regiexar/RELEASE-NOTES-v3.4.0.md).

La réussite des d100 est décidée sur le dé brut et le seuil ajusté. La modification du résultat s’applique ensuite aux seules réussites normales ; échecs et résultats remarquables restent bruts. Le reçu conserve l’ajustement demandé et indique son application effective, sans réinterpréter les anciens reçus.

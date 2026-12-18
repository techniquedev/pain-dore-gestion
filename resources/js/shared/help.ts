/**
 * Textes d'aide « Aide sur cet écran » (bouton « ? » en bas à droite).
 *
 * Tous les textes sont ici, pour être corrigés facilement : phrases courtes,
 * langage simple, sans jargon. Une page affiche les sections listées pour son
 * composant Inertia (HELP_BY_PAGE) ; une page absente de la liste n'a pas de
 * bouton d'aide.
 */

export interface HelpItem {
    /** Mot expliqué (en gras), facultatif. */
    term?: string;
    text: string;
}

export interface HelpSection {
    title: string;
    intro?: string;
    items: HelpItem[];
}

const SITES: HelpSection = {
    title: 'Sites & emplacements',
    intro: 'Chaque site a les trois mêmes emplacements. Ils sont créés automatiquement, avec les mêmes noms partout.',
    items: [
        { term: 'Site', text: 'Un lieu de l’entreprise : boulangerie, boutique ou dépôt. Un site désactivé garde tout son historique.' },
        { term: 'Magasin général', text: 'Le seul magasin, sur le site principal : il reçoit les achats et approvisionne les autres sites.' },
        { term: 'Boulangerie-Pâtisserie, Alimentation générale, Produits laitiers', text: 'Les trois emplacements de chaque site.' },
        {
            term: 'Production du site',
            text: 'Cochez ce que le site fabrique : il reçoit l’atelier correspondant. N’importe quel site peut produire.',
        },
        { term: 'Atelier', text: 'Les matières sorties pour la fabrication, en cours d’utilisation.' },
        { text: 'Les emplacements autorisés d’un produit se choisissent sur sa fiche. Le serveur refuse les autres.' },
    ],
};

const STOCKS: HelpSection = {
    title: 'Magasin & stocks',
    intro: 'Ce que le magasin général et les trois emplacements de chaque site ont en stock aujourd’hui.',
    items: [
        { text: 'Selon votre poste : les matières premières et, dans un second onglet, les produits finis.' },
        {
            term: 'Unité d’achat',
            text: 'L’unité dans laquelle on achète la matière (un sac de 50 kg, un carton de 12…) ; le stock est aussi compté dans cette unité.',
        },
        { term: 'Minimum', text: 'La quantité en dessous de laquelle il faut se réapprovisionner : la ligne passe alors en orange.' },
        { term: 'Coût de référence', text: 'Le prix retenu pour une unité d’achat : il sert à calculer la valeur du stock et le coût des recettes.' },
        { term: 'Rupture', text: 'Il ne reste plus rien : la ligne passe en rouge.' },
    ],
};

const NEW_MOVEMENT: HelpSection = {
    title: 'Nouveau mouvement',
    intro: 'Chaque entrée ou sortie de marchandise s’enregistre ici. Le stock ne peut jamais devenir négatif.',
    items: [
        { term: 'Entrée', text: 'De la marchandise arrive dans l’emplacement (livraison, achat) : le stock augmente.' },
        { term: 'Sortie', text: 'De la marchandise quitte l’emplacement (fabrication…) : le stock diminue. Un lot périmé est refusé.' },
        { term: 'Rebut', text: 'Marchandise perdue, cassée ou périmée : elle sort du stock. Le motif est obligatoire.' },
        { term: 'Ajustement', text: 'Corrige le stock après un comptage : -2 pour retirer, 3 pour ajouter. Le motif est obligatoire.' },
    ],
};

const MOVEMENTS: HelpSection = {
    title: 'Mouvements',
    intro: 'Le journal de toutes les entrées et sorties, du plus récent au plus ancien.',
    items: [
        { text: 'Un mouvement enregistré ne se modifie pas et ne s’efface pas : une erreur se corrige par un ajustement.' },
        { text: '« Masquée » : la quantité d’un bon de livraison réservée à d’autres postes.' },
        { text: '« Solde après » indique le stock de l’emplacement juste après ce mouvement.' },
        { text: 'Les filtres choisis s’affichent en puces au-dessus de la liste ; la croix d’une puce retire ce filtre.' },
    ],
};

const PRODUCTS: HelpSection = {
    title: 'Produits & tarifs',
    items: [
        { text: 'Les produits finis sont ce que l’on vend ; les matières premières sont ce que l’on achète pour fabriquer.' },
        { text: 'Le code d’un produit est attribué automatiquement, il ne change jamais.' },
        { text: 'Chaque produit a un prix détail et un prix gros. Seule la Direction peut les changer, et chaque changement est daté.' },
        { text: 'Le coût de revient d’un produit vient de sa fiche technique : quantité de chaque matière × son coût de référence.' },
        { text: 'À la création, la catégorie coche les emplacements habituels ; vous pouvez les changer.' },
        {
            text: 'Si un nom ressemble à celui d’un article existant, l’écran demande une confirmation. Un nom identique à un article actif est refusé.',
        },
        { text: 'Supprimer (direction, magasinier général) : seulement un article jamais utilisé. Son code n’est pas réutilisé.' },
        { term: 'Archiver', text: 'Pour un article déjà utilisé : il n’est plus proposé, son historique est gardé. La Direction peut le réactiver.' },
    ],
};

const PRODUCT: HelpSection = {
    title: 'Fiche produit',
    items: [
        { text: 'Les prix détail et gros sont gardés avec leur date : l’ancien prix reste visible dans l’historique.' },
        { text: 'Pour une matière, le coût de référence est le prix d’une unité d’achat ; il sert à la valeur du stock et au coût des recettes.' },
        { text: 'Seule la Direction peut modifier un prix ou un coût.' },
        { text: 'Emplacements autorisés : où ce produit peut être rangé. L’emplacement principal est obligatoire et proposé par défaut partout.' },
        { text: 'On ne peut pas retirer un emplacement où il reste du stock.' },
    ],
};

const RECIPE: HelpSection = {
    title: 'Fiche technique',
    items: [
        { text: 'Une fiche technique est la recette : les matières et leurs quantités pour une unité de production (par exemple 1 sac de farine).' },
        { text: 'Pour le pain, on part du poids de pâte : le nombre de pièces = poids de pâte ÷ poids d’une pièce.' },
        { text: 'Le coût matières est calculé avec les coûts de référence du jour.' },
        { text: 'Une fiche ne se modifie pas : on en crée une nouvelle version. Les anciennes versions restent consultables.' },
    ],
};

const USERS: HelpSection = {
    title: 'Utilisateurs',
    items: [
        { text: 'Chaque personne a son propre compte, avec un poste (rôle) sur un ou plusieurs sites. Le poste décide des écrans visibles.' },
        {
            text: 'Après plusieurs mots de passe faux de suite, le compte se verrouille : il faut le déverrouiller pour que la personne se reconnecte.',
        },
        { text: 'Un compte désactivé ne peut plus se connecter, mais son historique est gardé ; on peut le réactiver.' },
        { text: 'Les nouveaux comptes se créent uniquement depuis le serveur central.' },
    ],
};

const OVERVIEW: HelpSection = {
    title: 'Tableau de bord',
    items: [
        { text: 'Il résume l’activité de tous les sites, ou d’un seul site choisi en haut de l’écran.' },
        {
            text: 'La période (jour, mois, année) filtre les ventes, les mouvements et la production ; la valeur du stock est toujours celle d’aujourd’hui.',
        },
        { text: 'Les cartes grises annoncent les indicateurs qui arrivent avec les prochaines livraisons.' },
        { text: 'Les cartes du haut signalent ce qui demande votre attention, avec un lien pour agir.' },
    ],
};

const HOME: HelpSection = {
    title: 'Accueil',
    items: [
        { text: 'Les cartes du haut signalent ce qui demande votre attention, avec un lien pour agir.' },
        { text: 'Les raccourcis mènent aux écrans de votre poste ; ce sont les mêmes que dans le menu.' },
    ],
};

const DELIVERIES: HelpSection = {
    title: 'Bons de livraison',
    intro: 'Un bon suit la marchandise du magasin général jusqu’au site. Il n’a qu’un envoi et qu’une réception.',
    items: [
        {
            term: 'À préparer',
            text: 'La Direction a créé le bon et peut encore le modifier ou l’annuler. Le magasinier général envoie exactement ses quantités.',
        },
        {
            term: 'Modification demandée',
            text: 'Le magasinier général propose d’autres quantités, avec un motif. L’envoi est bloqué : la Direction accepte, ou refuse et le bon est annulé.',
        },
        { term: 'En cours de livraison', text: 'La marchandise est sortie du magasin général. Le site destinataire peut la réceptionner.' },
        {
            term: 'Réceptionné',
            text: 'Le gérant ou l’agent commercial a compté et saisi ce qu’il a reçu ; le stock du site est à jour. Le bon ne change plus : la Direction corrige par un ajustement de stock.',
        },
        { term: 'Annulé', text: 'Le bon est arrêté. S’il était déjà parti, ses quantités sont revenues à leur lieu de départ.' },
        { text: 'Chaque article a son emplacement d’arrivée : l’emplacement principal de sa fiche est proposé.' },
        { text: 'À la réception, comptez tout ce qui arrive. Les articles abîmés sont compris dans la quantité reçue, puis indiqués à part.' },
        {
            text: 'À l’envoi, le lot dont la date limite est la plus proche est proposé. Le magasinier général peut en choisir un autre. Un lot périmé ne part pas : il se met au rebut.',
        },
        {
            text: 'Le lot et la DLC viennent de l’envoi et ne se modifient pas : comptez lot par lot. Pour un article envoyé sans lot, ils sont facultatifs ; remplissez les deux pour que la péremption soit suivie.',
        },
    ],
};

const EVOLUTION: HelpSection = {
    title: 'Évolution',
    intro: 'Le stock d’un produit, mois par mois, calculé à partir de tous les mouvements.',
    items: [
        { text: 'Stock fin = stock début + entrées − sorties. Les ajustements comptent en entrée ou en sortie selon leur signe.' },
        { text: 'Pour le mois en cours, le stock fin est celui d’aujourd’hui.' },
        {
            text: 'Sur tous les sites, une livraison ne compte ni en entrée ni en sortie : la marchandise en route reste dans le stock, seul un écart à la réception compte.',
        },
        {
            text: 'Sur un seul site, les livraisons ont leurs propres colonnes si votre poste peut les voir ; sinon elles sont dans les entrées et sorties.',
        },
    ],
};

const ALERTS: HelpSection = {
    title: 'Alertes',
    intro: 'Une alerte s’ouvre seule quand un contrôle trouve un écart. La Direction les voit et les traite toutes ; le responsable de production voit et traite les alertes de production de son site ; le gérant voit les péremptions et les écarts de fond de son site ; le contrôleur voit les alertes de caisse du sien.',
    items: [
        { term: 'Écart', text: 'Quantité envoyée moins quantité reçue (articles abîmés compris dans le reçu).' },
        { term: 'Rendement trop bas', text: 'Une pétrissée donne moins d’équivalents pain standard par sac que le seuil.' },
        { term: 'Taux de rebut élevé', text: 'Trop de rebuts dans un lot. Les photos sont sur la fiche du lot.' },
        { term: 'Écart avec la recette', text: 'La pâtisserie a consommé nettement plus ou moins que la recette.' },
        { term: 'Écart de consommation', text: 'À la fin des jours couverts par un bon, l’atelier n’a pas déclaré tout ce qu’il a reçu.' },
        {
            term: 'Pâtons non retrouvés',
            text: 'Le compte des pâtons change entre le boulanger et le four, ou entre les pâtons reçus et les pains cuits plus les rebuts.',
        },
        {
            term: 'Écart sur la production reçue',
            text: 'Un site a compté autre chose que ce que l’atelier lui a envoyé. L’alerte va à la Direction et au responsable de production du site qui reçoit.',
        },
        { term: 'Péremption', text: 'Le soir, chaque lot encore en stock est signalé 2 jours avant sa date limite, puis la veille.' },
        {
            term: 'Écart de caisse',
            text: 'Les espèces comptées à la clôture ne correspondent pas au fond de caisse plus les ventes en espèces, même d’1 FCFA. La caisse est bloquée jusqu’au passage du contrôleur du site.',
        },
        {
            term: 'Écart de fond à l’ouverture',
            text: 'Le fond compté à l’ouverture n’est pas celui laissé à la clôture précédente de la caisse du site.',
        },
        { term: 'Écart de remise', text: 'Le montant reçu par le gérant ou la Direction n’est pas celui que le vendeur a remis.' },
        { term: 'Traiter', text: 'Indique que vous vous en occupez : l’alerte passe « En cours ».' },
        { term: 'Clôturer', text: 'Termine l’alerte, avec un commentaire obligatoire.' },
    ],
};

const ISSUES: HelpSection = {
    title: 'Sorties vers les ateliers',
    intro: 'Les matières passent à un atelier en deux validations : le bon, puis la confirmation de l’atelier.',
    items: [
        {
            text: 'Le lot dont la date limite est la plus proche est proposé. Vous pouvez en choisir un autre. Un lot périmé ne part pas : il se met au rebut.',
        },
        {
            text: 'Le magasin général prépare les demandes du responsable de production ou de la Direction, pour tous les sites. Sans demande, seule la Direction peut sortir des matières, avec un motif.',
        },
        { text: 'Un bon peut couvrir plusieurs jours : ce qui n’est pas utilisé reste dans l’atelier.' },
        { term: 'Émis', text: 'Le magasinier général ou la Direction a préparé le bon. Le stock n’a pas encore bougé.' },
        { term: 'Confirmé', text: 'L’atelier a vérifié et reçu les matières : elles passent dans son stock.' },
        { term: 'Refusé', text: 'L’atelier a refusé, avec un motif. Le stock n’a pas changé : il faut refaire un bon.' },
    ],
};

const REQUESTS: HelpSection = {
    title: 'Demandes de matières',
    intro: 'Le responsable de production demande pour les ateliers de son site ; la Direction peut le faire pour tous, s’il est absent.',
    items: [
        { text: 'Les matières partent toujours du magasin général vers l’atelier choisi, pour un ou plusieurs jours.' },
        { term: 'À préparer', text: 'Le magasinier général doit faire le bon de sortie. Vous pouvez encore annuler la demande.' },
        { term: 'Bon envoyé', text: 'L’atelier doit confirmer ce qu’il reçoit. S’il refuse, la demande revient « À préparer ».' },
        { text: 'Ce qui n’est pas utilisé reste dans le stock de l’atelier.' },
    ],
};

const DAIRY: HelpSection = {
    title: 'Demandes de produits laitiers',
    intro: 'Le gérant demande pour son site, la Direction décide, le producteur laitier produit et livre tous les sites.',
    items: [
        { term: 'À valider', text: 'La Direction n’a pas encore décidé. Le gérant peut encore annuler.' },
        { term: 'Validée', text: 'Le producteur laitier la voit et la prépare.' },
        { term: 'Refusée', text: 'Le motif de la Direction est affiché.' },
        { term: 'Terminée', text: 'Le producteur a tout envoyé, ou ne livrera pas le reste.' },
        { text: 'Le gérant compte ce qu’il reçoit dans « Réception de la production », sans voir la quantité envoyée.' },
    ],
};

const TARGETS: HelpSection = {
    title: 'Objectifs du jour',
    items: [
        { term: 'Objectif', text: 'Le nombre de pièces à produire ce jour-là. Laissez vide pour ne pas en fixer. Un jour passé ne se modifie plus.' },
        { term: 'Réel', text: 'Les pièces conformes déclarées. « En cours » : les pâtons pas encore cuits.' },
        { term: 'Écart', text: 'Réel moins objectif. En rouge, il manque des pièces.' },
        { term: 'Commandé', text: 'Ce que les clients attendent pour ce jour.' },
    ],
};

const ORDERS: HelpSection = {
    title: 'Commandes',
    items: [
        { text: 'Une commande va au boulanger ou au pâtissier du site choisi. Il la trouve dans « À produire ».' },
        { term: 'Prête', text: 'L’atelier a marqué tous ses produits.' },
        { text: 'La caissière en saisit une seulement quand le responsable de production est absent. Elle ne peut pas la modifier ensuite.' },
        { text: 'Une commande n’encaisse rien : la vente se fait à la caisse.' },
    ],
};

const TODO: HelpSection = {
    title: 'À produire',
    items: [
        { text: 'Les objectifs d’aujourd’hui pour votre site, et ce qui est déjà fait.' },
        { term: 'C’est prêt', text: 'Touchez ce bouton quand la quantité commandée est faite et mise de côté.' },
    ],
};

const KNEADING: HelpSection = {
    title: 'Nouvelle pétrissée',
    items: [
        { text: 'Déclarez les matières vraiment utilisées, puis les pâtons faits pour chaque format.' },
        {
            term: 'Partir d’un bon',
            text: 'Les matières du bon sont proposées ; pour un bon de plusieurs jours, la part d’un jour. Corrigez ce qui est différent.',
        },
        { text: 'Dans « Mes lots », remettez ensuite les pâtons à l’enfourneur.' },
        { term: 'EPS', text: 'Un équivalent pain standard correspond à 146 g de pâte. Le rendement est le nombre d’EPS par sac de 50 kg.' },
    ],
};

const OVEN: HelpSection = {
    title: 'Four',
    items: [
        { text: 'Comptez les pâtons que le boulanger vous remet, puis confirmez.' },
        { text: 'Après cuisson, déclarez les pains cuits et les rebuts. Chaque rebut a un motif et une photo.' },
        { text: 'Si le compte n’est pas juste, vous pouvez valider : l’écart est signalé au responsable de production et à la Direction.' },
        { text: 'Répartissez ensuite les pains cuits entre les sites, le vôtre compris.' },
    ],
};

const DISPATCH: HelpSection = {
    title: 'Répartition par site',
    items: [
        { text: 'Indiquez combien de pièces partent vers chaque site. Vous pouvez répartir un lot en plusieurs fois.' },
        { text: 'Produits laitiers : « demandés » rappelle ce que la Direction a validé pour le site et qui reste à livrer.' },
        { text: 'Le stock d’un site n’augmente que lorsque son gérant ou son agent a confirmé.' },
    ],
};

const ARRIVALS: HelpSection = {
    title: 'Réception de la production',
    items: [
        { text: 'Comptez chaque produit et saisissez ce que vous avez vraiment reçu. La quantité envoyée n’est pas affichée.' },
        { text: 'Votre compte entre dans le stock du site. Une différence est signalée automatiquement.' },
    ],
};

const RUN: HelpSection = {
    title: 'Nouvelle production',
    items: [
        { text: 'Choisissez la catégorie : les matières de l’atelier et les produits à déclarer s’affichent.' },
        { text: 'Déclarez les pièces conformes, puis les rebuts avec leur motif et une photo.' },
        { text: 'Un lot est créé par produit. Sa date limite vient de la durée de conservation du produit.' },
        { text: 'Produits laitiers : vous pouvez avancer la date limite, pas la repousser.' },
        { text: 'Après validation, répartissez les produits entre les sites.' },
    ],
};

const PRODUCTION: HelpSection = {
    title: 'Production',
    items: [
        { term: 'Rendement', text: 'Équivalents pain standard (146 g de pâte) obtenus par sac de farine de 50 kg.' },
        {
            term: 'Pâtons',
            text: 'Les pièces de pâte faites par le boulanger, avant cuisson. L’enfourneur les compte, puis déclare les pains cuits et les rebuts.',
        },
        { text: 'Le filtre Boulanger garde les lots que la personne a pétris, reçus au four ou cuits.' },
    ],
};

const REGISTER: HelpSection = {
    title: 'Caisse',
    intro: 'Le site a une seule caisse, tenue par une personne à la fois : ouvrez-la, vendez, puis comptez les espèces à la clôture.',
    items: [
        { term: 'Fond de caisse', text: 'Les espèces déjà dans le tiroir au début. Comptez-les avant d’ouvrir.' },
        { text: 'Un même ticket peut réunir des produits de Boulangerie-Pâtisserie, d’Alimentation générale et de Produits laitiers.' },
        { text: 'Touchez un produit pour l’ajouter au panier. Un produit sans stock ne peut pas être vendu.' },
        { term: 'Espèces', text: 'Saisissez ce que le client vous donne : la monnaie à rendre est calculée.' },
        { term: 'Mobile Money', text: 'Recopiez la référence du message de l’opérateur. Une référence ne sert qu’une fois.' },
        {
            term: 'Clôture',
            text: 'Comparez le fond initial et les ventes en espèces au total compté. Indiquez le fond à conserver, puis clôturez et transmettez la recette calculée.',
        },
        {
            term: 'Caisse bloquée',
            text: 'Si le montant compté n’est pas l’attendu, même d’1 FCFA, la caisse se bloque : plus d’ouverture, de vente ni de remise. Donnez votre explication, puis appelez le contrôleur du site.',
        },
        { text: 'Une erreur sur un ticket ? Le gérant ou la Direction peut l’annuler tant que la caisse est ouverte.' },
    ],
};

const TICKETS: HelpSection = {
    title: 'Tickets',
    items: [
        { text: 'Un ticket ne se modifie pas et ne s’efface pas. Son numéro n’est jamais réutilisé.' },
        { text: 'Le gérant ou la Direction peut annuler un ticket, avec un motif, tant que la caisse du vendeur est ouverte.' },
        { text: 'À l’annulation, les articles reviennent en stock dans leur lot. Le client doit être remboursé.' },
        { text: 'La recherche par numéro porte sur tous les jours.' },
    ],
};

const MY_SALES: HelpSection = {
    title: 'Mes ventes',
    items: [
        { text: 'Une ligne par produit vendu. Un vendeur voit ses ventes, le gérant celles de son site, la Direction toutes.' },
        { text: 'Un ticket annulé reste affiché, barré, avec son motif. Il ne compte pas dans les totaux.' },
        { text: 'Les totaux par produit portent sur toute la période choisie, même si la liste a plusieurs pages.' },
    ],
};

const CASH_SESSIONS: HelpSection = {
    title: 'Sessions de caisse',
    items: [
        { term: 'Fond', text: 'Les espèces présentes à l’ouverture.' },
        { term: 'Compté', text: 'Les espèces comptées à la clôture, fond compris.' },
        { term: 'Rapport', text: 'Le résumé de la clôture, à imprimer. Il est réservé à la personne qui a compté et à la Direction.' },
        {
            term: 'Clôturer',
            text: 'Le gérant ou la Direction peut clôturer la caisse oubliée d’un vendeur : comptez vous-même les espèces et donnez un motif.',
        },
        {
            term: 'Bloquée',
            text: 'Le montant compté n’était pas l’attendu. Le contrôleur du site la débloque ; son montant final devient le montant compté.',
        },
    ],
};

const CASH_BLOCKS: HelpSection = {
    title: 'Caisses bloquées',
    intro: 'Une caisse se bloque dès que le montant compté à la clôture diffère de l’attendu, même d’1 FCFA.',
    items: [
        { term: 'Explication', text: 'La personne qui a compté doit la donner avant le déblocage.' },
        {
            term: 'Débloquer',
            text: 'Réservé au contrôleur du site, une fois le problème réglé sur place : ce qui s’est passé, comment c’est résolu, et le montant final constaté.',
        },
        {
            term: 'Montant final',
            text: 'Il devient le montant de clôture officiel. La recette à remettre est calculée dessus, puis une nouvelle caisse peut s’ouvrir.',
        },
        { text: 'Le montant saisi à la clôture reste dans l’historique, sans être modifié.' },
        { text: 'La Direction voit toutes les caisses bloquées, mais ne les débloque pas.' },
    ],
};

const HANDOVERS: HelpSection = {
    title: 'Remise des recettes',
    items: [
        { text: 'La personne qui a compté la caisse remet les espèces, moins le fond qu’elle laisse dans le tiroir.' },
        {
            text: 'Le gérant du site et la Direction confirment chacun, dans n’importe quel ordre, ce qu’ils ont reçu. Sur un site sans gérant, la Direction confirme seule.',
        },
        {
            text: 'Le gérant et la Direction voient le montant annoncé et saisissent chacun le montant effectivement reçu. La Direction voit les écarts.',
        },
        { text: 'Le gérant verse ensuite à la Direction les remises qu’il a reçues et qu’elle n’a pas déjà reçues : « Remettre à la Direction ».' },
        { text: 'On ne confirme pas sa propre remise. Une confirmation ou un versement enregistré ne change plus.' },
        { text: 'Le Mobile Money n’est pas à remettre : il est déjà sur le compte de l’entreprise.' },
    ],
};

const SHELF: HelpSection = {
    title: 'Mise en rayon',
    items: [
        {
            text: 'Les produits partent toujours du magasin général, vers un emplacement du site principal. La caisse vend le stock des trois emplacements du site.',
        },
        { text: 'Le lot dont la date limite est la plus proche est proposé. Vous pouvez en choisir un autre. Les lots suivent les produits.' },
        { text: 'Pour chaque article, seuls les emplacements autorisés par sa fiche sont proposés, le principal d’abord.' },
        { text: 'Un article mal rangé ? Seule la Direction le déplace d’un emplacement à un autre, avec un motif, sur tous les sites.' },
        { text: 'Un lot périmé ne va pas en rayon : il se met au rebut.' },
    ],
};

/** Sections d'aide par page (nom du composant Inertia). */
export const HELP_BY_PAGE: Record<string, HelpSection[]> = {
    home: [HOME],
    overview: [OVERVIEW],
    'stocks/index': [STOCKS, NEW_MOVEMENT],
    'stocks/movements': [MOVEMENTS, NEW_MOVEMENT],
    'stocks/deliveries/index': [DELIVERIES],
    'stocks/deliveries/show': [DELIVERIES],
    'stocks/evolution': [EVOLUTION],
    'stocks/issues': [ISSUES],
    'production/materials': [ISSUES],
    'production/kneading': [KNEADING],
    'production/oven': [OVEN],
    'production/requests': [REQUESTS],
    'production/dairy-requests': [DAIRY],
    'production/targets': [TARGETS],
    'production/orders': [ORDERS],
    'production/todo': [TODO],
    'production/dispatch': [DISPATCH],
    'production/arrivals': [ARRIVALS],
    'production/bake': [OVEN],
    'production/run': [RUN],
    'production/index': [PRODUCTION],
    'production/show': [PRODUCTION],
    'production/yields': [PRODUCTION],
    'alerts/index': [ALERTS],
    'shop/register': [REGISTER],
    'shop/sales': [TICKETS],
    'shop/sale': [TICKETS],
    'shop/my-sales': [MY_SALES],
    'shop/sessions': [CASH_SESSIONS],
    'shop/handovers': [HANDOVERS],
    'shop/blocks': [CASH_BLOCKS],
    'stocks/shelf': [SHELF],
    'admin/sites/index': [SITES],
    'admin/products/index': [PRODUCTS],
    'admin/products/show': [PRODUCT],
    'admin/recipes/show': [RECIPE],
    'admin/recipes/form': [RECIPE],
    'admin/users/index': [USERS],
    'admin/users/create': [USERS],
};

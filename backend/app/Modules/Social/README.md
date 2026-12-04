# Module Social : publications sur les réseaux sociaux

L'organisateur connecte les pages de son organisation (Facebook, Instagram, LinkedIn, TikTok), puis publie un événement publié sur plusieurs réseaux à la fois, tout de suite ou à une date choisie.

- Chaque réseau reçoit son propre lien : `{page de l'événement}?src={réseau}&cmp={publication}`. Les visites venues de ce lien sont comptées par source (statistiques), et une commande payée garde l'identifiant de la publication (`orders.campaign_id`). L'écran de la publication montre donc, par réseau, les visites depuis le jour de la publication et les ventes.
- Instagram et TikTok ne publient qu'avec une image : l'affiche de l'événement est obligatoire. Leur lien n'est pas cliquable dans le texte, l'organisateur le met aussi dans sa bio.
- Le texte ne dépasse pas la limite du réseau le plus court choisi (`config/social.php`).
- `social:dispatch` (chaque minute) lance les publications programmées. `PublishSocialPost` publie réseau par réseau : une erreur passagère est retentée, sauf si le réseau a pu recevoir la publication (on ne publie jamais deux fois).
- Tables `social_accounts`, `social_posts`, `social_targets` : `organization_id`, RLS. Le jeton d'accès d'un compte est chiffré en base et jamais renvoyé par l'API.

## Mode démo (`simulated`)

C'est le mode par défaut (`SOCIAL_FACEBOOK_MODE`, `SOCIAL_INSTAGRAM_MODE`, `SOCIAL_LINKEDIN_MODE`, `SOCIAL_TIKTOK_MODE`). « Connecter » crée un compte fictif au nom de l'organisation, et une publication va dans le journal du serveur. En production, ce mode coupe le réseau.

## Passage en réel (à faire)

Le mode réel n'est pas encore écrit. Il demande, pour chaque réseau, une connexion OAuth (l'organisateur autorise kassEvent sur sa page) et une application kassEvent validée par le réseau. Il faudra :

| Réseau | Clés | Autorisations et validation |
| --- | --- | --- |
| Facebook | `META_APP_ID`, `META_APP_SECRET` (developers.facebook.com, application de type Entreprise) | `pages_show_list`, `pages_manage_posts`, `pages_read_engagement` ; examen de l'application par Meta et vérification de l'entreprise |
| Instagram | les mêmes clés Meta | `instagram_basic`, `instagram_content_publish` ; un compte Instagram professionnel relié à une page Facebook |
| LinkedIn | `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` (linkedin.com/developers) | `w_organization_social`, `r_organization_social` ; accès au produit Community Management API, sur demande |
| TikTok | `TIKTOK_CLIENT_KEY`, `TIKTOK_CLIENT_SECRET` (developers.tiktok.com) | `video.publish` ou publication de photos (Content Posting API) ; audit de l'application, sans lequel les publications restent privées |

Comptez plusieurs semaines pour les validations : elles demandent une politique de confidentialité en ligne, une vidéo de démonstration et, chez Meta, des documents de l'entreprise.

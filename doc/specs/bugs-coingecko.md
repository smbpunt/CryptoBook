# Plan : bugs CoinGecko

Couvre le point 2 de `roadmap.md` : les 3 bugs CoinGecko de `doc/bug.md` (symbole trop court, un appel par coin, coin créé pendant une panne). Une migration (longueur de `symbol`), une nouvelle commande, une ligne de cron. `crypto:updatePrices` garde son appel `simple/price`, découpé en lots.

## État des lieux

- `Cryptocurrency::symbol` : `length: 8`. `libelle` et `symbol` sont non nuls en base, sans contrainte de validation.
- `CoinDataUpdater::updateAll()` : un `CoingeckoClient::getCoin()` par coin (`coins/{id}`), un seul flush à la fin. Planifié chaque nuit à 3 h 05 (`MainSchedule`).
- 200 coins en prod. `crypto:updatePrices` (toutes les 15 min) envoie les 200 ids dans une seule URL `simple/price`.
- Client `coingecko.client` : sur un 429, 3 nouveaux essais espacés de 60 s (`config/packages/framework.yaml`).
- Création dans l'admin : le formulaire n'a que `isStable`, `libelleCoingecko`, `color`. `CryptocurrencyListener` (`prePersist`) appelle `CoinDataUpdater::update()`, qui journalise l'échec et laisse `libelle` nul : erreur SQL au flush.
- Images : 3 colonnes (`urlImgThumb`, `urlImgSmall`, `urlImgLarge`), seule `urlImgThumb` est affichée (8 usages dans 5 templates, admin, dashboard).
- `new Cryptocurrency()` hors tests : `AppFixtures` seulement, qui renseigne `libelle` et `symbol`.

## Décisions

| Sujet | Options | Retenu |
|---|---|---|
| Longueur de `symbol` | 16, 32 / 255 | 255, comme les autres chaînes de l'entité. |
| Mise à jour nocturne | un appel par coin avec pause / `coins/markets` | `coins/markets` : nom, symbole, prix, market cap. Les images ne sont plus touchées par `crypto:updateDatas`. |
| Images | dériver les URL de la grande image / colonne unique / appel par coin | Appel par coin `coins/{id}` : à la création dans l'admin, puis par `crypto:updateImages`, le 1er du mois à 4 h 05. |
| Cadence des appels par coin | pause explicite / nouvel essai sur 429 | Rien de plus : le nouvel essai sur 429 du client suffit. |
| Échec d'un lot `coins/markets` | continuer avec les autres lots / tout arrêter | Tout arrêter : rien n'est modifié, erreur `critical`, nouvel essai la nuit suivante. |
| Panne à la création d'un coin | `NotBlank` sur `libelle` et `symbol` / erreur posée par le contrôleur | Appel CoinGecko dans `CryptocurrencyCrudController` (modèle : `FiatCurrencyCrudController::fetchRates`), erreur sur le champ `libelleCoingecko`. Pas de `NotBlank`. |
| `CryptocurrencyListener` | le garder en filet / le supprimer | Supprimé : un seul chemin de création, l'admin. |

## Schéma (`src/Cryptocurrency/Entity/`)

- `Cryptocurrency::symbol` : `length: 255`. Migration par `make:migration` (un `ALTER COLUMN`), puis `doctrine:migrations:migrate --env=test -n`.

## Client (`src/Coingecko/`)

- `CoingeckoClient::getCoins(array $ids): array` (`@param list<string>`, `@return array<string, Coin>` indexé par id CoinGecko, `@throws CoingeckoUnavailableException`) :
  - `[]` : aucun appel, renvoie `[]`.
  - lots de 100 ids (`array_chunk`), un `GET coins/markets` par lot avec `vs_currency=usd`, `ids=<ids séparés par des virgules>`, `per_page=250`, `page=1`.
  - chaque élément de la réponse : `id` → `new Coin(name, symbol, priceUsd: current_price, marketCapUsd: market_cap)`, images laissées nulles. Élément sans `id` chaîne : ignoré.
  - un coin inconnu de CoinGecko est absent du résultat. Un lot en échec lève l'exception (les lots déjà lus sont perdus).
- `CoingeckoClient::getUsdPrices()` : mêmes lots de 100 ids, un `GET simple/price` par lot, résultats fusionnés. Signature et comportement inchangés sinon (`[]` : aucun appel ; un lot en échec lève l'exception). Constante privée `BATCH_SIZE = 100` partagée par les deux méthodes.
- `getCoin()` et le DTO `Coin` ne changent pas.

## Mise à jour (`src/Cryptocurrency/Updater/`, `Command/`)

- `CoinDataUpdater::updateAll()` :
  - ids de tous les coins (`libelleCoingecko` non nul), `getCoins($ids)`.
  - `CoingeckoUnavailableException` : `critical` (`Cannot fetch the CoinGecko data: {error}`), retour sans flush.
  - coin présent : `setLibelle`, `setSymbol`, `setPriceUsd`, `setMcapUsd`, chacun seulement si la valeur reçue n'est pas nulle. Les images ne sont pas modifiées.
  - coin absent : `warning` (`No CoinGecko data for {coin}`), coin inchangé.
  - un flush à la fin.
- `CoinDataUpdater::fill(Cryptocurrency $cryptocurrency): void` (`@throws CoingeckoUnavailableException`), remplace `update()` :
  - `getCoin()` sur `libelleCoingecko`, exception non rattrapée.
  - `name` ou `symbol` nul dans la réponse : `CoingeckoUnavailableException` (`CoinGecko returned no name or symbol for "<id>"`).
  - renseigne nom, symbole, puis prix, market cap et les 3 images quand ils ne sont pas nuls. Pas de flush.
- `App\Cryptocurrency\Updater\CoinImageUpdater::updateAll(): void` (final readonly, mêmes dépendances que `CoinDataUpdater`) :
  - pour chaque coin : `getCoin()`, puis `setUrlImgThumb` / `Small` / `Large` pour chaque image non nulle. Rien d'autre n'est modifié.
  - `CoingeckoUnavailableException` sur un coin : `error` (`Cannot fetch the CoinGecko images of {coin}: {error}`), on passe au suivant.
  - un flush à la fin.
- `CryptocurrencyCommands::updateImages()` : `#[AsCommand(name: 'crypto:updateImages', description: 'Updates the images of every coin from CoinGecko')]`, succès : `Images updated from CoinGecko.`. La description de `crypto:updateDatas` devient `Updates name, symbol, price and market cap of every coin from CoinGecko`.
- `MainSchedule` : `RecurringMessage::cron('5 4 1 * *', new RunCommandMessage('crypto:updateImages'))`.
- Supprimer `src/Cryptocurrency/EventListener/CryptocurrencyListener.php` et son test.

## Admin (`src/Admin/Controller/CryptocurrencyCrudController.php`)

- Constructeur : `CoinDataUpdater`.
- `createNewFormBuilder()` : écouteur `FormEvents::POST_SUBMIT` `fetchCoin(FormEvent)`, calqué sur `FiatCurrencyCrudController::fetchRates` :
  - données qui ne sont pas un `Cryptocurrency`, ou formulaire invalide : rien.
  - `CoinDataUpdater::fill()` ; sur `CoingeckoUnavailableException` : `FormError` sur `libelleCoingecko`, `CoinGecko ne donne pas cette crypto : <message de l'exception>`.
- Le formulaire d'édition ne change pas.
- Docblock de classe : « A coin is created with its CoinGecko data, or not at all. »

## Ordre des commits

1. `fix(cryptocurrency): accept symbols longer than 8 characters` (test rouge d'abord, entité, migration)
2. `feat(coingecko): fetch several coins in one call, by batches of 100` (`getCoins()` et lots de `getUsdPrices()`)
3. `fix(cryptocurrency): update the coin data with grouped calls`
4. `feat(cryptocurrency): refresh the coin images monthly`
5. `fix(admin): turn a CoinGecko failure into a form error when creating a coin` (supprime le listener)
6. `docs: update CLAUDE.md, the roadmap and the bug list`

Dernier commit :
- `CLAUDE.md` (bloc « Projet ») : ajouter `crypto:updateImages` à la liste des commandes, avec « `crypto:updateDatas` : `coins/markets`, sans les images ».
- `doc/bug.md` : retirer les 3 lignes CoinGecko, ajouter sous « Repéré, non tranché » :
  - « Admin : changer l'identifiant CoinGecko d'un coin existant ne vérifie rien, les données de l'ancien coin restent jusqu'à la mise à jour suivante. »
- `doc/roadmap.md` : point 2 ajouté à la ligne « Correctifs » de « Fait », points suivants renumérotés.

## Tests

- `CoingeckoClientTest` :
  - `getCoins(['bitcoin', 'ethereum'])` : un appel à `coins/markets` avec `vs_currency=usd` et `ids=bitcoin,ethereum`, résultat indexé par id, `priceUsd` et `marketCapUsd` lus, images nulles.
  - 150 ids : 2 appels (100 puis 50).
  - `[]` : aucun appel.
  - coin absent de la réponse : absent du résultat.
  - 500 sur le second lot : `CoingeckoUnavailableException`.
  - `getUsdPrices()` avec 150 ids : 2 appels `simple/price` (100 puis 50), les 150 prix fusionnés.
- `CryptoUpdateDatasCommandTest` (réécrit) : réponse `coins/markets` avec bitcoin (nom, symbole de 12 caractères `BTCLONGSYMBL`, prix 42, cap 1000) et usd-coin, sans ethereum → un seul appel HTTP ; bitcoin mis à jour et son symbole de 12 caractères relu depuis la base ; ethereum garde son prix de 2000 ; `urlImgThumb` de bitcoin inchangé. Second test : 500 → commande en succès, aucun coin modifié.
- `tests/Cryptocurrency/Command/CryptoUpdateImagesCommandTest` : `coins/bitcoin` et `coins/usd-coin` répondent, `coins/ethereum` en 500 → les 3 images de bitcoin sont enregistrées, ethereum garde les siennes, le prix de bitcoin n'a pas changé.
- `CoinDataUpdaterTest` : `fill()` renseigne nom, symbole, prix, cap et 3 images ; `fill()` lève l'exception sur une réponse sans `name`.
- `CryptocurrencyCrudControllerTest` :
  - création avec CoinGecko disponible : coin enregistré avec nom, symbole et `urlImgThumb`.
  - création avec CoinGecko en 500 : 422, « CoinGecko ne donne pas cette crypto », aucun coin créé.
  - création d'un id inconnu (404) : même erreur, aucun coin créé.
- `MainScheduleTest` : `crypto:updateImages` ajoutée à la liste attendue.

## Hors périmètre

- Revérification de l'id CoinGecko à l'édition : notée dans `doc/bug.md`.
- Suppression de `urlImgSmall` / `urlImgLarge`, clé d'API CoinGecko, pause explicite entre les appels.

## À vérifier

- Nombre d'ids accepté par `simple/price` et `coins/markets` sur l'API publique : si 100 est refusé, baisser `BATCH_SIZE`.

- Forme réelle de la réponse `coins/markets` (`id`, `symbol`, `name`, `current_price`, `market_cap`) : `curl 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&ids=bitcoin,usd-coin'`.
- EasyAdmin affiche bien l'erreur posée sur `libelleCoingecko` et répond 422 (comme `FiatCurrencyCrudControllerTest::testCodeUnknownToFixerIsAFormError`).

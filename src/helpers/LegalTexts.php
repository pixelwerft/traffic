<?php

namespace pixelwerft\traffic\helpers;

/**
 * Suggested legal texts: a clause for the imprint (automated access and AI training) and a paragraph for the privacy
 * policy that describes what the plugin records. Suggestions without legal guarantee – to be adapted and checked.
 *
 * The privacy paragraph follows the settings: a part that is switched off is left out.
 */
final class LegalTexts
{
    public const LANGUAGES = ['de' => 'Deutsch', 'fr' => 'Français', 'it' => 'Italiano', 'en' => 'English'];

    /**
     * @param array{organisation?:string,email?:string,content?:string,site?:string} $params
     * @return array{imprint:string,privacy:string}
     */
    public static function build(string $language, array $params, bool $watch, bool $referrals): array
    {
        $t = self::TEXTS[$language] ?? self::TEXTS['en'];
        $vars = [
            '{organisation}' => trim($params['organisation'] ?? '') ?: $t['placeholderOrganisation'],
            '{email}' => trim($params['email'] ?? '') ?: $t['placeholderEmail'],
            '{content}' => trim($params['content'] ?? '') ?: $t['placeholderContent'],
            '{site}' => trim($params['site'] ?? ''),
        ];

        $imprint = implode("\n\n", [
            $t['imprintTitle'],
            $t['imprintSource'],
            $t['imprintRule'],
            $t['imprintConditions'],
            $t['imprintContact'],
        ]);

        $privacy = [$t['privacyTitle']];
        if ($watch && $referrals) {
            $privacy[] = $t['privacyBoth'];
        } elseif ($watch) {
            $privacy[] = $t['privacyBots'];
        } elseif ($referrals) {
            $privacy[] = $t['privacyReferrals'];
        } else {
            $privacy[] = $t['privacyNothing'];
        }
        if ($watch || $referrals) {
            $privacy[] = $t['privacyData'];
            $privacy[] = $t['privacyPurpose'];
        }

        return [
            'imprint' => strtr($imprint, $vars),
            'privacy' => strtr(implode("\n\n", $privacy), $vars),
        ];
    }

    private const TEXTS = [
        'de' => [
            'placeholderOrganisation' => '[Organisation]',
            'placeholderEmail' => '[E-Mail-Adresse]',
            'placeholderContent' => '[z. B. Verzeichnisse, Termine, Meldungen]',
            'imprintTitle' => 'Automatisierte Abfragen und KI-Training',
            'imprintSource' => 'Die Inhalte und Daten dieser Website, insbesondere {content}, werden von {organisation} erarbeitet und gepflegt. Massgebend ist der aktuelle Stand auf dieser Website.',
            'imprintRule' => 'Das systematische oder automatisierte Abrufen, Kopieren, Auswerten oder Weiterverbreiten dieser Inhalte und Daten, etwa durch Scraping, Crawler oder Schnittstellen, ist nur mit vorgängiger, ausdrücklicher und schriftlicher Zustimmung von {organisation} erlaubt. Dasselbe gilt für die Nutzung zum Training von KI-Modellen. Ohne Zustimmung ist es untersagt, auch für nicht kommerzielle Angebote. Suchmaschinen sind davon ausgenommen.',
            'imprintConditions' => "Wird eine Zustimmung erteilt, gelten folgende Bedingungen:\n– {organisation} wird als Quelle genannt, mit Link und Datum des Stands.\n– Inhalte werden nicht verändert oder sinnentstellt wiedergegeben.\n– Aufgehobene oder geänderte Einträge werden umgehend entfernt oder nachgeführt.",
            'imprintContact' => 'Anfragen richten Sie bitte an {email}.',
            'privacyTitle' => 'Zugriffe durch KI-Dienste',
            'privacyBoth' => 'Diese Website zählt Zugriffe von Programmen, mit denen KI-Anbieter Inhalte für das Training, für ihre Suche oder für eine einzelne Anfrage abrufen, sowie Besuche, die über einen KI-Dienst (z. B. ChatGPT oder Perplexity) auf die Website gelangen.',
            'privacyBots' => 'Diese Website zählt Zugriffe von Programmen, mit denen KI-Anbieter Inhalte für das Training, für ihre Suche oder für eine einzelne Anfrage abrufen.',
            'privacyReferrals' => 'Diese Website zählt Besuche, die über einen KI-Dienst (z. B. ChatGPT oder Perplexity) auf die Website gelangen.',
            'privacyNothing' => 'Diese Website erfasst derzeit keine Zugriffe durch KI-Dienste.',
            'privacyData' => 'Ausgewertet werden dafür der Name des Programms aus der Browserkennung (User-Agent) bzw. der verweisende Dienst, die aufgerufene Seite und der Statuscode. Gespeichert wird nur eine Zählung pro Tag. IP-Adressen werden dafür nicht gespeichert, und es werden keine Cookies gesetzt. Ein Rückschluss auf einzelne Personen ist nicht möglich.',
            'privacyPurpose' => 'Zweck ist, die Nutzung unserer Inhalte durch KI-Dienste nachzuvollziehen und unsere Nutzungsbedingungen durchzusetzen. Soweit die DSGVO anwendbar ist, stützt sich die Verarbeitung auf unser berechtigtes Interesse (Art. 6 Abs. 1 lit. f DSGVO).',
        ],
        'fr' => [
            'placeholderOrganisation' => '[Organisation]',
            'placeholderEmail' => '[adresse e-mail]',
            'placeholderContent' => '[p. ex. répertoires, dates, communiqués]',
            'imprintTitle' => 'Requêtes automatisées et entraînement de l’IA',
            'imprintSource' => 'Les contenus et données de ce site, en particulier {content}, sont élaborés et tenus à jour par {organisation}. Seul l’état actuel publié sur ce site fait foi.',
            'imprintRule' => 'La consultation, la copie, l’analyse ou la diffusion systématiques ou automatisées de ces contenus et données, notamment par scraping, robots d’indexation ou interfaces, ne sont autorisées qu’avec l’accord préalable, exprès et écrit de {organisation}. Il en va de même pour leur utilisation à des fins d’entraînement de modèles d’IA. Sans accord, elles sont interdites, y compris pour des offres non commerciales. Les moteurs de recherche en sont exceptés.',
            'imprintConditions' => "Si un accord est donné, les conditions suivantes s’appliquent :\n– {organisation} est citée comme source, avec un lien et la date de l’état consulté.\n– Les contenus ne sont ni modifiés ni reproduits de manière à en altérer le sens.\n– Les entrées supprimées ou modifiées sont retirées ou mises à jour sans délai.",
            'imprintContact' => 'Les demandes sont à adresser à {email}.',
            'privacyTitle' => 'Accès par des services d’IA',
            'privacyBoth' => 'Ce site compte les accès de programmes par lesquels des fournisseurs d’IA récupèrent des contenus pour l’entraînement, pour leur recherche ou pour une requête ponctuelle, ainsi que les visites qui arrivent sur le site par un service d’IA (p. ex. ChatGPT ou Perplexity).',
            'privacyBots' => 'Ce site compte les accès de programmes par lesquels des fournisseurs d’IA récupèrent des contenus pour l’entraînement, pour leur recherche ou pour une requête ponctuelle.',
            'privacyReferrals' => 'Ce site compte les visites qui arrivent sur le site par un service d’IA (p. ex. ChatGPT ou Perplexity).',
            'privacyNothing' => 'Ce site n’enregistre actuellement aucun accès par des services d’IA.',
            'privacyData' => 'Sont évalués à cet effet le nom du programme tiré de l’identification du navigateur (user agent) ou le service de provenance, la page consultée et le code de statut. Seul un comptage par jour est enregistré. Les adresses IP ne sont pas enregistrées à cet effet et aucun cookie n’est déposé. Il n’est pas possible d’en déduire l’identité de personnes.',
            'privacyPurpose' => 'Le but est de comprendre l’utilisation de nos contenus par des services d’IA et de faire respecter nos conditions d’utilisation. Dans la mesure où le RGPD s’applique, ce traitement repose sur notre intérêt légitime (art. 6, par. 1, let. f RGPD).',
        ],
        'it' => [
            'placeholderOrganisation' => '[Organizzazione]',
            'placeholderEmail' => '[indirizzo e-mail]',
            'placeholderContent' => '[p. es. elenchi, date, comunicati]',
            'imprintTitle' => 'Interrogazioni automatizzate e addestramento dell’IA',
            'imprintSource' => 'I contenuti e i dati di questo sito, in particolare {content}, sono elaborati e aggiornati da {organisation}. Fa stato la versione attuale pubblicata su questo sito.',
            'imprintRule' => 'Il recupero, la copia, l’analisi o la diffusione sistematici o automatizzati di questi contenuti e dati, ad esempio tramite scraping, crawler o interfacce, sono consentiti solo con il consenso preventivo, esplicito e scritto di {organisation}. Lo stesso vale per il loro utilizzo per l’addestramento di modelli di IA. Senza consenso sono vietati, anche per offerte non commerciali. Sono esclusi i motori di ricerca.',
            'imprintConditions' => "Se il consenso è concesso, valgono le seguenti condizioni:\n– {organisation} è citata come fonte, con link e data della versione.\n– I contenuti non sono modificati né riprodotti in modo da alterarne il senso.\n– Le voci soppresse o modificate sono rimosse o aggiornate senza indugio.",
            'imprintContact' => 'Le richieste vanno indirizzate a {email}.',
            'privacyTitle' => 'Accessi da parte di servizi di IA',
            'privacyBoth' => 'Questo sito conta gli accessi di programmi con cui i fornitori di IA recuperano contenuti per l’addestramento, per la loro ricerca o per una singola richiesta, nonché le visite che giungono sul sito tramite un servizio di IA (p. es. ChatGPT o Perplexity).',
            'privacyBots' => 'Questo sito conta gli accessi di programmi con cui i fornitori di IA recuperano contenuti per l’addestramento, per la loro ricerca o per una singola richiesta.',
            'privacyReferrals' => 'Questo sito conta le visite che giungono sul sito tramite un servizio di IA (p. es. ChatGPT o Perplexity).',
            'privacyNothing' => 'Questo sito al momento non registra accessi da parte di servizi di IA.',
            'privacyData' => 'A tale scopo vengono valutati il nome del programma ricavato dall’identificativo del browser (user agent) o il servizio di provenienza, la pagina richiamata e il codice di stato. Viene salvato solo un conteggio giornaliero. Gli indirizzi IP non vengono salvati a tale scopo e non vengono impostati cookie. Non è possibile risalire a singole persone.',
            'privacyPurpose' => 'Lo scopo è capire come i servizi di IA utilizzano i nostri contenuti e far rispettare le nostre condizioni d’uso. Nella misura in cui si applica il GDPR, il trattamento si basa sul nostro legittimo interesse (art. 6 par. 1 lett. f GDPR).',
        ],
        'en' => [
            'placeholderOrganisation' => '[Organisation]',
            'placeholderEmail' => '[email address]',
            'placeholderContent' => '[e.g. directories, dates, announcements]',
            'imprintTitle' => 'Automated access and AI training',
            'imprintSource' => 'The content and data of this website, in particular {content}, are compiled and maintained by {organisation}. The current version on this website is authoritative.',
            'imprintRule' => 'Systematic or automated retrieval, copying, analysis or redistribution of this content and data, for example by scraping, crawlers or interfaces, is only permitted with the prior, express and written consent of {organisation}. The same applies to its use for training AI models. Without consent it is prohibited, including for non-commercial services. Search engines are exempt.',
            'imprintConditions' => "If consent is given, the following conditions apply:\n– {organisation} is named as the source, with a link and the date of the version used.\n– Content is not altered or reproduced in a way that distorts its meaning.\n– Withdrawn or changed entries are removed or updated without delay.",
            'imprintContact' => 'Please send requests to {email}.',
            'privacyTitle' => 'Access by AI services',
            'privacyBoth' => 'This website counts requests of programs that AI providers use to fetch content for training, for their search or for a single question, as well as visits that reach the website through an AI service (e.g. ChatGPT or Perplexity).',
            'privacyBots' => 'This website counts requests of programs that AI providers use to fetch content for training, for their search or for a single question.',
            'privacyReferrals' => 'This website counts visits that reach the website through an AI service (e.g. ChatGPT or Perplexity).',
            'privacyNothing' => 'This website currently does not record access by AI services.',
            'privacyData' => 'For this, the name of the program from the browser identification (user agent) or the referring service, the requested page and the status code are evaluated. Only a count per day is stored. IP addresses are not stored for this purpose and no cookies are set. No conclusions about individual persons are possible.',
            'privacyPurpose' => 'The purpose is to understand how AI services use our content and to enforce our terms of use. Where the GDPR applies, the processing is based on our legitimate interest (Art. 6(1)(f) GDPR).',
        ],
    ];
}

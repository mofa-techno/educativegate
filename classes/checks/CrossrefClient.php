<?php

/**
 * @file classes/checks/CrossrefClient.php
 *
 * Looks DOIs up in the Crossref REST API (https://api.crossref.org/works/DOI),
 * several at a time, with short time limits, so a check never waits long.
 * Without network access from the server every DOI comes back as "error"
 * and the check that uses it is skipped.
 */

namespace EducativeGate\checks;

class CrossrefClient
{
    /** Most DOIs looked up in one check. */
    public const MAX_DOIS = 60;

    /** Seconds for all lookups of one check together; the DOIs left are not checked. */
    public const TIME_BUDGET = 20;

    /** @var string e-mail for Crossref's "polite pool" (faster, recommended) */
    private $mailto;
    /** @var int seconds per request */
    private $timeout;

    public function __construct(string $mailto = '', int $timeout = 6)
    {
        $this->mailto = $mailto;
        $this->timeout = $timeout;
    }

    /**
     * @param list<string> $dois lower-case DOIs ("10.1086/681947")
     * @return array<string,array{status:string, title?:string, year?:int}>
     *         status: found | missing (Crossref does not know it) | error (no answer)
     */
    public function lookup(array $dois): array
    {
        $dois = array_slice(array_values(array_unique($dois)), 0, self::MAX_DOIS);
        if (!$dois) {
            return [];
        }
        if (!function_exists('curl_multi_init')) {
            return array_fill_keys($dois, ['status' => 'error']);
        }
        $agent = 'EducativeGate (OJS plugin; https://github.com/mofa-techno/educativegate'
            . ($this->mailto !== '' ? '; mailto:' . $this->mailto : '') . ')';
        $results = [];
        $answered = false;
        $start = microtime(true);
        // Three at a time: Crossref refuses (429) more parallel requests. DOIs
        // without an answer are asked again, after a pause, while there is time.
        $queue = array_chunk($dois, 3);
        $tries = [];
        while ($queue) {
            $chunk = array_shift($queue);
            if (microtime(true) - $start > self::TIME_BUDGET) {
                break;
            }
            $multi = curl_multi_init();
            $handles = [];
            foreach ($chunk as $doi) {
                $url = 'https://api.crossref.org/works/' . rawurlencode($doi)
                    . ($this->mailto !== '' ? '?mailto=' . rawurlencode($this->mailto) : '');
                $h = curl_init($url);
                curl_setopt_array($h, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => min(4, $this->timeout),
                    CURLOPT_TIMEOUT => $this->timeout,
                    CURLOPT_USERAGENT => $agent,
                    CURLOPT_HTTPHEADER => ['Accept: application/json'],
                ]);
                curl_multi_add_handle($multi, $h);
                $handles[$doi] = $h;
            }
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running) {
                    curl_multi_select($multi, 1.0);
                }
            } while ($running && $status === CURLM_OK);
            $unreachable = true;
            foreach ($handles as $doi => $h) {
                $code = (int) curl_getinfo($h, CURLINFO_HTTP_CODE);
                $results[$doi] = self::parseResponse($code, (string) curl_multi_getcontent($h));
                if ($code > 0) { // any answer, also "too many requests"
                    $unreachable = false;
                }
                curl_multi_remove_handle($multi, $h);
                curl_close($h);
            }
            curl_multi_close($multi);
            if ($unreachable && !$answered) {
                break;   // no answer at all: the server cannot reach Crossref
            }
            $answered = true;
            $again = [];
            foreach ($chunk as $doi) {
                if ($results[$doi]['status'] === 'error' && ($tries[$doi] = ($tries[$doi] ?? 0) + 1) < 3) {
                    $again[] = $doi;
                }
            }
            if ($again) {
                $queue[] = $again;
                usleep(700000);
            }
        }
        foreach ($dois as $doi) {
            $results[$doi] = $results[$doi] ?? ['status' => 'error'];
        }
        return $results;
    }

    /**
     * One answer of the Crossref API: 200 with the work, 404 for an unknown DOI.
     *
     * @return array{status:string, title?:string, year?:int}
     */
    public static function parseResponse(int $code, string $body): array
    {
        if ($code === 404) {
            return ['status' => 'missing'];
        }
        if ($code !== 200) {
            return ['status' => 'error'];
        }
        $json = json_decode($body, true);
        $msg = is_array($json) && isset($json['message']) && is_array($json['message']) ? $json['message'] : null;
        if ($msg === null) {
            return ['status' => 'error'];
        }
        $year = $msg['issued']['date-parts'][0][0] ?? ($msg['published']['date-parts'][0][0] ?? null);
        return [
            'status' => 'found',
            'title' => isset($msg['title'][0]) ? (string) $msg['title'][0] : '',
            'year' => $year !== null ? (int) $year : 0,
        ];
    }

    /**
     * DOIs in a reference entry ("https://doi.org/10.1086/681947", "doi:10.1086/681947").
     *
     * @return list<string> lower case, without trailing punctuation
     */
    public static function doisIn(string $entry): array
    {
        $out = [];
        if (preg_match_all('#\b10\.\d{4,9}/[^\s"<>]+#iu', $entry, $m)) {
            foreach ($m[0] as $doi) {
                $out[] = mb_strtolower(rtrim($doi, '.,;:)]}\'"'));
            }
        }
        return array_values(array_unique($out));
    }
}

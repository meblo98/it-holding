<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Suivi du trafic maison : aucune donnée personnelle (pas d'IP, pas de nom), seulement un identifiant
 * anonyme de visiteur et de session. Les robots et l'équipe (connectée) ne sont pas comptés.
 */
class Analytics
{
    private const BOT = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|telegram|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python-requests|axios|^whatsapp\//i';

    public static function isBot(?Request $request = null): bool
    {
        $ua = (string) ($request ?? request())->userAgent();

        return $ua === '' || (bool) preg_match(self::BOT, $ua);
    }

    public static function device(?Request $request = null): string
    {
        $ua = (string) ($request ?? request())->userAgent();

        if (preg_match('/ipad|tablet/i', $ua)) {
            return 'tablet';
        }

        return preg_match('/mobile|android|iphone/i', $ua) ? 'mobile' : 'desktop';
    }

    public static function visitorId(Request $request): string
    {
        $id = $request->attributes->get('ith_vid') ?: $request->cookie('ith_vid');

        if (!$id || !preg_match('/^[A-Za-z0-9]{24}$/', (string) $id)) {
            $id = Str::random(24);
            Cookie::queue(Cookie::make('ith_vid', $id, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax'));
        }

        $request->attributes->set('ith_vid', $id);

        return $id;
    }

    /** Origine de la visite, mémorisée à la première page de la session. @return array{source:string,host:?string,campaign:?string} */
    public static function trafficSource(Request $request): array
    {
        if ($cached = $request->session()->get('ith_src')) {
            return $cached;
        }

        $utm = Str::lower((string) $request->query('utm_source', ''));
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST) ?: null;
        $host = $host ? Str::lower(preg_replace('/^www\./', '', $host)) : null;
        $own = Str::lower(preg_replace('/^www\./', '', (string) $request->getHost()));
        if ($host === $own) {
            $host = null;
        }

        $aliases = ['fb' => 'facebook', 'ig' => 'instagram', 'wa' => 'whatsapp', 'yt' => 'youtube', 'tt' => 'tiktok'];
        $source = 'direct';

        if ($utm !== '') {
            $source = $aliases[$utm] ?? Str::limit($utm, 30, '');
        } elseif ($request->query('ref') || $request->query('partner') || $request->cookie('partner_ref')) {
            $source = 'partenaire';
        } elseif ($host) {
            $source = match (true) {
                (bool) preg_match('/(^|\.)(google|bing|yahoo|duckduckgo|qwant|ecosia)\./', $host) => 'recherche',
                (bool) preg_match('/facebook\.com|(^|\.)fb\.com|fb\.me/', $host)                    => 'facebook',
                str_contains($host, 'instagram.com')                                                 => 'instagram',
                (bool) preg_match('/tiktok/', $host)                                                 => 'tiktok',
                (bool) preg_match('/youtube|youtu\.be/', $host)                                      => 'youtube',
                (bool) preg_match('/(^|\.)t\.co$|twitter\.com|(^|\.)x\.com$/', $host)               => 'twitter',
                str_contains($host, 'linkedin')                                                      => 'linkedin',
                (bool) preg_match('/whatsapp|wa\.me/', $host)                                        => 'whatsapp',
                default                                                                              => 'site_externe',
            };
        }

        $result = [
            'source'   => $source,
            'host'     => $host ? Str::limit($host, 120, '') : null,
            'campaign' => $request->query('utm_campaign') ? Str::limit((string) $request->query('utm_campaign'), 80, '') : null,
        ];

        $request->session()->put('ith_src', $result);

        return $result;
    }

    /** Enregistre un événement ; ne doit jamais faire échouer la page. */
    public static function record(string $type, array $data = []): void
    {
        try {
            $request = request();

            if (!$request || !$request->hasSession() || self::isBot($request)) {
                return;
            }
            if ($request->user()?->isStaff()) {
                return;
            }

            $src = self::trafficSource($request);

            AnalyticsEvent::create([
                'visitor_id'    => self::visitorId($request),
                'session_id'    => substr(sha1($request->session()->getId()), 0, 32),
                'type'          => $type,
                'path'          => isset($data['path']) ? Str::limit($data['path'], 255, '') : Str::limit('/' . ltrim($request->path(), '/'), 255, ''),
                'product_id'    => $data['product_id'] ?? null,
                'order_id'      => $data['order_id'] ?? null,
                'user_id'       => $request->user()?->id,
                'source'        => $src['source'],
                'referrer_host' => $src['host'],
                'campaign'      => $src['campaign'],
                'device'        => self::device($request),
                'meta'          => $data['meta'] ?? null,
                'created_at'    => now(),
            ]);
        } catch (\Throwable $e) {
            // le suivi ne doit jamais bloquer le site
        }
    }
}

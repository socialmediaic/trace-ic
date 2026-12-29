<?php
declare(strict_types=1);

// redireccion de slugs cortos y armado de mensaje para whatsapp
$configFile = __DIR__ . '/api/config.php';
if (!file_exists($configFile)) {
    $configFile = __DIR__ . '/api/config.example.php';
}
$config = require $configFile;

date_default_timezone_set($config['app']['timezone'] ?? 'America/Lima');

require_once __DIR__ . '/api/Database.php';
use TraceIC\Database;

$fallbackUrl = $config['app']['default_fallback_url'] ?? 'https://icontinental.edu.pe';

$rawSlug = $_GET['slug'] ?? '';
if ($rawSlug === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $rawSlug = trim($uriPath, '/');
}
$slug = preg_replace('/[^a-zA-Z0-9\-_]/', '', $rawSlug);

if ($slug === '' || in_array(strtolower($slug), ['app', 'api', 'assets', 'index.php', 'redirect.php'], true)) {
    header('Location: /app/', true, 302);
    exit;
}

function cleanCampaignCode(string $raw): string
{
    $noAccents = strtr($raw, [
        'á' => 'A', 'é' => 'E', 'í' => 'I', 'ó' => 'O', 'ú' => 'U', 'ñ' => 'N',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N',
    ]);
    $upper = strtoupper(trim($noAccents));
    $withUnderscore = preg_replace('/\s+/', '_', $upper);
    $clean = preg_replace('/[^A-Z0-9_]/', '', (string) $withUnderscore);
    $clean = preg_replace('/_+/', '_', (string) $clean);
    return substr(trim((string) $clean, '_'), 0, 30) ?: 'PORTALWEB';
}

try {
    Database::init($config);
    $pdo = Database::getConnection();

    // periodo activo por defecto
    $activePeriod = '202710';
    try {
        $pRow = $pdo->query("SELECT code FROM periods WHERE is_active = 1 LIMIT 1")->fetchColumn();
        if ($pRow) {
            $activePeriod = (string) $pRow;
        }
    } catch (\Throwable $e) {
        
    }

    // busca por slug o por codigo corto
    $link = false;
    try {
        $stmt = $pdo->prepare('SELECT * FROM links WHERE LOWER(slug) = LOWER(:slug) OR LOWER(short_code) = LOWER(:sc) LIMIT 1');
        $stmt->execute(['slug' => $slug, 'sc' => $slug]);
        $link = $stmt->fetch();
    } catch (\Throwable $e) {
        $stmt = $pdo->prepare('SELECT * FROM links WHERE LOWER(slug) = LOWER(:slug) LIMIT 1');
        $stmt->execute(['slug' => $slug]);
        $link = $stmt->fetch();
    }

    if (!$link) {
        $lowerSlug = strtolower($slug);
        $stmtFallback = $pdo->query('SELECT * FROM links ORDER BY is_master_route DESC, id ASC LIMIT 1');
        $link = $stmtFallback->fetch() ?: [
            'id'              => 1,
            'slug'            => $slug,
            'channel'         => 'web_institucional',
            'period'          => $activePeriod,
            'campaign'        => 'PORTALWEB',
            'career'          => 'Diseño de Modas',
            'subcampaign'     => 'Portal Web',
            'whatsapp_phone'  => '51987654321',
            'status'          => 'active',
        ];
        if (in_array($lowerSlug, ['pauta', 'link-ads', 'tiktok'], true)) {
            $link['channel'] = 'link_ads';
            $link['slug'] = 'pauta';
        } elseif (in_array($lowerSlug, ['asesor', 'asesores', 'asesor-prospector'], true)) {
            $link['channel'] = 'asesor_prospector';
            $link['slug'] = 'asesor';
        } elseif (in_array($lowerSlug, ['nurturing', 'crm'], true)) {
            $link['channel'] = 'mailing_sms_chattigo';
            $link['slug'] = 'nurturing';
        } else {
            $link['channel'] = 'web_institucional';
            $link['slug'] = 'organico';
        }
    }

    if (($link['status'] ?? 'active') !== 'active') {
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $fallbackUrl, true, 302);
        exit;
    }

    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? '0.0.0.0';
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }

    // descartamos previews de wsp, meta, tiktok, safelinks, etc
    $isBot = false;
    if ($method === 'HEAD' || $method === 'OPTIONS' || strlen($userAgent) < 12) {
        $isBot = true;
    } elseif (stripos($userAgent, 'WhatsApp') !== false && stripos($userAgent, 'Mozilla/') === false) {
        $isBot = true;
    } else {
        $botKeywords = [
            'facebookexternalhit', 'Facebot', 'Meta-ExternalAgent',
            'TikTokSpider', 'Bytespider', 'TelegramBot', 'Twitterbot', 'LinkedInBot',
            'Googlebot', 'bingbot', 'BingPreview', 'SafeLinks', 'HeadlessChrome', 'curl/', 'python-requests'
        ];
        foreach ($botKeywords as $kw) {
            if (stripos($userAgent, $kw) !== false) {
                $isBot = true;
                break;
            }
        }
    }

    $paramPeriod = trim($_GET['periodo'] ?? '');
    $paramCampaign = trim($_GET['campana'] ?? $_GET['c'] ?? '');
    $paramCareer = trim($_GET['carrera'] ?? '');
    $paramUtm = trim($_GET['subcanal'] ?? $_GET['utm'] ?? $_GET['subcampana'] ?? $_GET['asesor'] ?? '');
    $paramPhone = preg_replace('/\D/', '', (string) ($_GET['tel'] ?? ''));

    $finalPeriod = preg_match('/^20[2-3]\d(10|20|30)$/', $paramPeriod)
        ? $paramPeriod
        : (!empty($link['period']) ? (string) $link['period'] : $activePeriod);

    $finalCampaign = $paramCampaign !== ''
        ? cleanCampaignCode($paramCampaign)
        : cleanCampaignCode((string) ($link['campaign'] ?: 'PORTALWEB'));

    $finalCareer = $paramCareer !== ''
        ? $paramCareer
        : ((string) ($link['career'] ?? 'Diseño de Modas'));

    $finalSubcampaign = $paramUtm !== ''
        ? $paramUtm
        : ((string) ($link['subcampaign'] ?: 'portal-web'));

    $channelNames = [
        'web_institucional'    => 'Orgánico',
        'link_ads'             => 'Pauta',
        'mailing_sms_chattigo' => 'Nurturing (mixto)',
        'asesor_prospector'    => 'Asesor / Prospector',
    ];
    $channelDisplay = $channelNames[$link['channel']] ?? 'Orgánico';

    // para que links antiguos de asesores no caigan en organico por fallback
    if ($link['channel'] !== 'asesor_prospector') {
        $hasAsesorParam = trim($_GET['asesor'] ?? '') !== '';
        if ($hasAsesorParam) {
            $link['channel'] = 'asesor_prospector';
            $channelDisplay = $channelNames['asesor_prospector'];
        } elseif ($finalSubcampaign !== '') {
            try {
                $advCheckStmt = $pdo->prepare('SELECT name FROM advisors WHERE LOWER(TRIM(name)) = LOWER(TRIM(:n)) LIMIT 1');
                $advCheckStmt->execute(['n' => $finalSubcampaign]);
                if ($advCheckStmt->fetch()) {
                    $link['channel'] = 'asesor_prospector';
                    $channelDisplay = $channelNames['asesor_prospector'];
                }
            } catch (\Throwable $e) {
                
            }
        }
    }

    // si viene con parametros largos buscamos el link exacto para jalar su id y telefono
    if ($paramUtm !== '' || $paramCampaign !== '' || $paramCareer !== '') {
        try {
            $matchStmt = $pdo->prepare('
                SELECT * FROM links
                WHERE channel = :ch
                  AND LOWER(subcampaign) = LOWER(:sub)
                  AND LOWER(campaign) = LOWER(:camp)
                  AND LOWER(career) = LOWER(:car)
                ORDER BY (period = :per) DESC, id DESC LIMIT 1
            ');
            $matchStmt->execute([
                'ch'   => $link['channel'],
                'sub'  => $finalSubcampaign,
                'camp' => $finalCampaign,
                'car'  => $finalCareer,
                'per'  => $finalPeriod,
            ]);
            $matchedLink = $matchStmt->fetch();
            if ($matchedLink) {
                $link = $matchedLink;
            }
        } catch (\Throwable $e) {
            
        }
    }

    $secretSalt = $config['app']['secret_key'] ?? 'trace_ic_salt';
    $visitorHash = hash('sha256', $ip . '|' . $userAgent . '|' . $link['id'] . '|' . date('Y-m-d') . '|' . $secretSalt);

    $phone = $paramPhone !== '' ? $paramPhone : preg_replace('/\D/', '', (string) ($link['whatsapp_phone'] ?: '51987654321'));
    $advisorName = null;

    // codigo campaña_periodo que lee chattigo
    $attentionCode = $finalCampaign . '_' . $finalPeriod;

    if ($link['channel'] === 'asesor_prospector') {
        $advisorName = $finalSubcampaign ?: 'Asesor';
        try {
            $advStmt = $pdo->prepare('SELECT name, phone_number FROM advisors WHERE LOWER(name) = LOWER(:n) LIMIT 1');
            $advStmt->execute(['n' => $advisorName]);
            $advRow = $advStmt->fetch();
            if ($advRow) {
                $advisorName = (string) $advRow['name'];
                $finalSubcampaign = $advisorName;
                if ($paramPhone === '') {
                    $phone = preg_replace('/\D/', '', (string) $advRow['phone_number']);
                }
            }
        } catch (\Throwable $e) {
            
        }
        $message = "Hola {$advisorName}, quisiera más información sobre {$finalCareer}, en el Instituto y Escuela Superior Continental. Mi código de atención es {$attentionCode}";
    } else {
        $subchannelText = $finalSubcampaign;
        $message = "Hola, vengo de {$subchannelText}, quisiera más información sobre {$finalCareer}, en el Instituto y Escuela Superior Continental. Mi código de atención es {$attentionCode}";
    }

    $shortIdentifier = !empty($link['short_code'])
        ? (string) $link['short_code']
        : (string) strtok((string) $link['slug'], '?');
    $shortLinkDisplay = substr('trace.icontinental.edu.pe/' . $shortIdentifier, 0, 250);

    // unico por dia + filtro de doble tap (< 3s)
    $isUnique = 0;
    if (!$isBot) {
        $burstStmt = $pdo->prepare("
            SELECT id, clicked_at FROM click_events
            WHERE link_id = :link_id AND visitor_hash = :vhash
            ORDER BY id DESC LIMIT 1
        ");
        $burstStmt->execute(['link_id' => $link['id'], 'vhash' => $visitorHash]);
        $lastVisit = $burstStmt->fetch();

        if (!$lastVisit) {
            $isUnique = 1;
        } else {
            $elapsed = time() - strtotime((string) $lastVisit['clicked_at']);
            if ($elapsed >= 0 && $elapsed < 3) {
                $isBot = true;
            }
        }
    }

    $finalDestinationUrl = 'https://api.whatsapp.com/send?phone=' . rawurlencode($phone) . '&text=' . rawurlencode($message);
    $isPurgeableEvent = (!empty($link['is_purgeable']) || !empty($_GET['test']) || preg_match('/prueba|test|demo|simulaci/i', $finalSubcampaign)) ? 1 : 0;

    $nowDateTime = date('Y-m-d H:i:s');
    $nowDate = date('Y-m-d');

    try {
        $insertStmt = $pdo->prepare("
            INSERT INTO click_events (
                link_id, clicked_at, clicked_date, is_bot, is_unique, visitor_hash,
                channel, period, campaign, career, subcampaign, advisor_name, whatsapp_phone, short_link, is_purgeable
            ) VALUES (
                :link_id, :clicked_at, :clicked_date, :is_bot, :is_unique, :visitor_hash,
                :channel, :period, :campaign, :career, :subcampaign, :advisor, :phone, :short_link, :is_purgeable
            )
        ");
        $insertStmt->execute([
            'link_id'      => $link['id'],
            'clicked_at'   => $nowDateTime,
            'clicked_date' => $nowDate,
            'is_bot'       => $isBot ? 1 : 0,
            'is_unique'    => $isUnique,
            'visitor_hash' => $visitorHash,
            'channel'      => $link['channel'],
            'period'       => $finalPeriod,
            'campaign'     => $finalCampaign,
            'career'       => $finalCareer,
            'subcampaign'  => $finalSubcampaign,
            'advisor'      => $advisorName,
            'phone'        => $phone,
            'short_link'   => $shortLinkDisplay,
            'is_purgeable' => $isPurgeableEvent,
        ]);
    } catch (\Throwable $colErr) {
        $insertStmt = $pdo->prepare("
            INSERT INTO click_events (
                link_id, clicked_at, clicked_date, is_bot, is_unique, visitor_hash,
                channel, campaign, subcampaign, short_link
            ) VALUES (
                :link_id, :clicked_at, :clicked_date, :is_bot, :is_unique, :visitor_hash,
                :channel, :campaign, :subcampaign, :short_link
            )
        ");
        $insertStmt->execute([
            'link_id'      => $link['id'],
            'clicked_at'   => $nowDateTime,
            'clicked_date' => $nowDate,
            'is_bot'       => $isBot ? 1 : 0,
            'is_unique'    => $isUnique,
            'visitor_hash' => $visitorHash,
            'channel'      => $link['channel'],
            'campaign'     => $finalCampaign,
            'subcampaign'  => $finalSubcampaign,
            'short_link'   => $shortLinkDisplay,
        ]);
    }

    $updateStmt = $pdo->prepare("
        UPDATE links SET
            total_clicks = total_clicks + :human_inc,
            unique_visitors = unique_visitors + :unique_inc,
            total_bot_hits = total_bot_hits + :bot_inc,
            last_clicked_at = CASE WHEN :is_human = 1 THEN NOW() ELSE last_clicked_at END
        WHERE id = :id
    ");
    $updateStmt->execute([
        'human_inc'  => $isBot ? 0 : 1,
        'unique_inc' => $isUnique,
        'bot_inc'    => $isBot ? 1 : 0,
        'is_human'   => $isBot ? 0 : 1,
        'id'         => $link['id'],
    ]);

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Location: ' . $finalDestinationUrl, true, 302);
    exit;

} catch (\Throwable $e) {
    error_log('[TraceIC Redirect Error] ' . $e->getMessage());
    header('Location: ' . $fallbackUrl, true, 302);
    exit;
}

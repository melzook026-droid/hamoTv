<?php

date_default_timezone_set('Africa/Cairo');

// استقبال ID المباراة
$match_id = isset($_GET['id']) ? intval($_GET['id']) : 4837166; // ID من المثال
$apiKey = "BlackCode_Secret_2026";

// دالة جلب البيانات العامة
function getApiData($url) {
    $context = stream_context_create([
        'http' => ['timeout' => 5, 'ignore_errors' => true, 'header' => "User-Agent: Mozilla/5.0\r\n"]
    ]);
    $response = @file_get_contents($url, false, $context);
    return $response ? json_decode($response, true) : null;
}

// دالة بسيطة لعمل Slug
function makeSlug($string) {
    $string = str_replace(' ', '-', trim($string));
    return $string;
}

// دالة نجم المباراة
function calculateManOfTheMatch($lineupData, $hID, $aID) {
    $maxRating = 0.0; $bestPlayerId = 0; $teams = [$hID, $aID];
    if(isset($lineupData['lineup_data']['data']['lineup'])) {
        foreach ($teams as $tid) {
            if (isset($lineupData['lineup_data']['data']['lineup'][$tid]['lineup'])) {
                foreach ($lineupData['lineup_data']['data']['lineup'][$tid]['lineup'] as $player) {
                    $rate = floatval($player['rating'] ?? 0);
                    if ($rate > $maxRating) { $maxRating = $rate; $bestPlayerId = $player['player']['row_id']; }
                }
            }
        }
    }
    return ($maxRating < 1.0) ? 0 : $bestPlayerId;
}

// =================================================================================
// دالة أيقونات FontAwesome للأحداث
// =================================================================================
function getEventIconClass($type) {
    switch ($type) {
        case 'goal': 
            return 'fa-solid fa-futbol'; // كرة
        case 'sub':
            return 'fa-solid fa-arrow-right-arrow-left'; // تبديل
        case 'yellow_card':
            return 'fa-solid fa-square'; // بطاقة (يتم تلوينها بال CSS)
        case 'red_card':
            return 'fa-solid fa-square'; // بطاقة (يتم تلوينها بال CSS)
        case 'whistle':
            return 'fa-solid fa-flag-checkered'; // صافرة/راية
        case 'cancelled_goal':
            return 'fa-solid fa-ban'; // هدف ملغي
        case 'offside':
            return 'fa-solid fa-flag'; // تسلل
        case 'woodwork':
            return 'fa-solid fa-bullseye'; // العارضة
        case 'video':
            return 'fa-solid fa-circle-play'; // فيديو
        default:
            return 'fa-solid fa-circle-info';
    }
}

// =================================================================================
// 2. معالجة AJAX (API الداخلي للتحديث)
// =================================================================================
if (isset($_GET['action']) && $_GET['action'] == 'refresh') {
    header('Content-Type: application/json');
    
    // جلب البيانات بالروابط الجديدة
    $infoData = getApiData("https://yallalive24.com/api/match_info.php/$match_id?key=$apiKey");
    
    // هيكلة البيانات بناء على JSON الجديد
    $matchRoot = $infoData['source_data']['data'] ?? [];
    $matchInfo = $matchRoot; // البيانات الأساسية هنا
    
    // ملاحظة: ال JSON الخاص بال events المرسل في المثال كان قائمة مباريات
    // سنحاول جلب Events من الرابط الجديد، إذا كانت البنية مختلفة يجب تعديل المعالجة
    $eventsData = getApiData("https://yallalive24.com/api/match_events.php/$match_id?key=$apiKey");
    // التحقق من مكان البيانات في الـ Events JSON
    $events = [];
    if(isset($eventsData['data']['data']) && is_array($eventsData['data']['data'])) {
       // في حال كان الرابط يعيد قائمة مباريات بدلاً من أحداث، سنفترض فارغ لتجنب الخطأ
       // أو إذا كان الـ Match ID موجود داخل القائمة
       $events = []; 
       // *تنويه*: بناءً على JSON الأحداث المرسل (قائمة مباريات)، لا يوجد تفاصيل دقيقة (Goals Timeline).
       // سيتم الاعتماد على المصفوفة الفارغة لتجنب الخطأ إلا إذا توفرت بيانات داخلية.
    }

    $videoLinks = $matchInfo['video_links'] ?? [];
    $homeId = $matchInfo['home_team']['row_id'];
    $awayId = $matchInfo['away_team']['row_id'];
    $penaltiesData = $matchInfo['penalties'] ?? null;

    $goalVideos = [];
    // معالجة فيديوهات الأهداف إن وجدت
    if (!empty($events)) {
        foreach ($events as $ev) {
            if (!empty($ev['event_video'])) {
                $goalVideos[] = [
                    'type' => 'goal',
                    'title' => ($ev['status_name'] ?? 'هدف') . ' - ' . ($ev['player_name']['title'] ?? ''),
                    'time' => $ev['time_minute'] ?? 0,
                    'link' => $ev['event_video']
                ];
            }
        }
    }

    $response = [
        'home_score' => $matchInfo['home_scores'],
        'away_score' => $matchInfo['away_scores'],
        'status' => $matchInfo['status'],
        'live' => $matchInfo['live'],
        'match_timestamp' => $matchInfo['match_timestamp'],
        'ht_time' => $matchInfo['ht_time'],
        'server_time' => time(),
        'penalties_score' => $penaltiesData, 
        
        'events_html' => renderEventsTimeline($events, $homeId, $matchInfo['status'], null, $homeId, $awayId),
        // تم حذف stats_html
        'videos_html' => renderVideoSection($videoLinks, $goalVideos),
        'comment' => $matchInfo['comment'] ?? '',
        'channels_html' => renderChannelsSection($matchInfo['channel_commm'] ?? [])
    ];
    echo json_encode($response);
    exit;
}

// =================================================================================
// 3. دوال العرض (PHP HTML Generators)
// =================================================================================

function renderVideoSection($mainLinks, $goalVideos) {
    $html = '<div class="video-grid-container">'; $hasContent = false;
    if (!empty($mainLinks)) {
        $hasContent = true;
        foreach ($mainLinks as $vid) {
            $type = $vid['type']; $link = $vid['video_link']; $title = "مشاهدة الفيديو"; $icon = "fa-play"; $bgClass = "vid-card-default";
            if ($type == 14) { $title = "ملخص المباراة"; $icon = "fa-clapperboard"; $bgClass = "vid-card-highlight"; }
            elseif ($type == 13) { $title = "المباراة كاملة"; $icon = "fa-video"; $bgClass = "vid-card-full"; }
            elseif ($type == 11) { $title = "الأهداف"; $icon = "fa-futbol"; }
            $html .= '<a href="'.$link.'" target="_blank" class="video-card '.$bgClass.' click-effect"><div class="vc-icon-box"><i class="fa-solid '.$icon.'"></i></div><div class="vc-content"><div class="vc-title">'.$title.'</div><div class="vc-sub">رابط خارجي</div></div><div class="vc-arrow"><i class="fa-solid fa-arrow-up-right-from-square"></i></div></a>';
        }
    }
    if (!empty($goalVideos)) {
        $hasContent = true;
        $html .= '<div class="vid-section-title"><i class="fa-solid fa-futbol"></i> أهداف المباراة</div>';
        foreach ($goalVideos as $gv) {
            $html .= '<a href="'.$gv['link'].'" target="_blank" class="video-card vid-card-goal click-effect"><div class="vc-icon-box goal"><i class="fa-solid fa-circle-play"></i></div><div class="vc-content"><div class="vc-title">'.$gv['title'].'</div><div class="vc-sub">الدقيقة '.$gv['time'].'</div></div><div class="vc-arrow"><i class="fa-solid fa-chevron-left"></i></div></a>';
        }
    }
    if (!$hasContent) return '<div class="empty-state"><i class="fa-solid fa-video-slash"></i><p>لا توجد مقاطع فيديو متاحة حالياً</p></div>';
    $html .= '</div>';
    return $html;
}

function renderChannelsSection($channels) {
    if (empty($channels)) return '';
    $html = '<div class="list-header">القنوات الناقلة والمعلقين</div><div class="channels-grid">';
    foreach ($channels as $ch) {
        $chName = $ch['channel_name'] ?? 'قناة غير محددة';
        $chId = $ch['channel'] ?? 0;
        $chSlug = makeSlug($chName);
        
        $comName = $ch['commentator_name'] ?? '-';
        $comId = $ch['commentator'] ?? 0;
        $comSlug = makeSlug($comName);

        // رابط القناة
        $chLink = "channel.php?id=$chId&slug=$chSlug";
        // رابط المعلق
        $comLink = "commentator.php?id=$comId&slug=$comSlug";

        $html .= '<div class="channel-box click-effect">
                    <div class="ch-icon"><i class="fa-solid fa-tv"></i></div>
                    <div class="ch-info">
                        <a href="'.$chLink.'" class="ch-name" style="display:block;">'.$chName.'</a>
                        <div class="ch-mic"><i class="fa-solid fa-microphone"></i> <a href="'.$comLink.'">'.$comName.'</a></div>
                    </div>
                  </div>';
    }
    $html .= '</div>';
    return $html;
}

function renderEventsTimeline($events, $homeId, $matchStatus, $penaltiesDetail, $hId, $aId) {
    if ($matchStatus == 0) return '<div class="locked-events-state"><div class="les-icon"><i class="fa-solid fa-lock"></i></div><div class="les-title">الأحداث مخفية حالياً</div><div class="les-sub">ستظهر أحداث المباراة والتبديلات والأهداف هنا بمجرد إطلاق صافرة البداية.</div></div>';
    $html = '<div class="timeline-box">';
    
    if (empty($events)) return '<div class="empty-state"><i class="fa-regular fa-clock"></i><p>لا توجد أحداث مسجلة حتى الآن</p></div>';
    
    foreach ($events as $ev) {
        $type = $ev['type']; // تحتاج مطابقة أنواع الأحداث مع الـ API الجديد
        
        // صافرات البداية والنهاية (مثال)
        if ($type == 100) {
            $statusMapping = [1=>'بداية المباراة', 2=>'نهاية الشوط الأول', 3=>'بداية الشوط الثاني', 4=>'نهاية المباراة'];
            if (isset($statusMapping[$ev['status']])) {
                $txt = $statusMapping[$ev['status']];
                $html .= '<div class="match-event-item start-end-match"><i class="'.getEventIconClass('whistle').'"></i><div class="text"><span class="title">'.$txt.'</span></div></div>';
            }
            continue;
        }

        $isHomeTeamEvent = ($ev['team_id'] == $homeId);
        $sideClass = $isHomeTeamEvent ? 'side-left' : 'side-right';
        
        $time = $ev['time_minute'] ?? 0; 
        if (isset($ev['time_plus']) && $ev['time_plus'] > 0) $time .= '+' . $ev['time_plus'];
        
        $pName = $ev['player_name']['title'] ?? ''; 
        $subTxt = ''; 
        $iconClass = ''; 
        $colorClass = '';
        
        // --- تحديد الأيقونة والنص بناءً على النوع والحالة (FontAwesome) ---
        switch ($type) {
            case 1: // هدف
                $iconClass = getEventIconClass('goal'); 
                $colorClass = 'evt-goal'; 
                $assist = $ev['assist_player_name']['title'] ?? ''; 
                $subTxt = $assist ? "صناعة: $assist" : "هدف"; 
                if (isset($ev['status_name']) && strpos($ev['status_name'], 'جزاء') !== false) { 
                    $subTxt = "ركلة جزاء ناجحة"; 
                } 
                break;

            case 6: // ركلة جزاء
                $iconClass = getEventIconClass('goal'); 
                $colorClass = 'evt-goal'; 
                $subTxt = "ركلة جزاء ناجحة"; 
                break;

            case 2: // بطاقة صفراء
                $iconClass = getEventIconClass('yellow_card'); 
                $colorClass = 'evt-card yellow'; 
                $subTxt = "بطاقة صفراء"; 
                break;

            case 3: // بطاقة حمراء
                $iconClass = getEventIconClass('red_card'); 
                $colorClass = 'evt-card red'; 
                $subTxt = "بطاقة حمراء"; 
                break;

            case 8: // تبديل
                $iconClass = getEventIconClass('sub'); 
                $colorClass = 'evt-sub'; 
                $inP = $ev['player_name']['title'] ?? 'لاعب'; 
                $outP = $ev['assist_player_name']['title'] ?? 'لاعب'; 
                $pName = '<span class="txt-in">'.$inP.'</span>'; 
                $subTxt = '<span class="txt-out">'.$outP.'</span>'; 
                break;

            case 7: // VAR
                $iconClass = getEventIconClass('cancelled_goal'); 
                $colorClass = 'evt-var';
                $pName = $ev['player_name']['title'] ?? 'VAR';
                $subTxt = 'هدف ملغي';
                break;

            default: 
                $iconClass = 'fa-solid fa-info'; 
                $subTxt = $ev['status_name'] ?? ''; 
        }

        // زر الفيديو
        $vidBtn = ''; 
        if (!empty($ev['event_video'])) {
            $vidBtn = '<div class="video-icon"><a href="'.$ev['event_video'].'" target="_blank"><i class="'.getEventIconClass('video').'"></i></a></div>';
        }
        
        $html .= '<div class="event-item '.$sideClass.'">
                    <div class="ev-time">'.$time.'\'</div>
                    <div class="ev-bubble '.$colorClass.' click-effect">
                        <div class="ev-icon-wrapper"><i class="'.$iconClass.'"></i></div>
                        <div class="ev-details"><div class="ev-title">'.$pName.'</div><div class="ev-desc">'.$subTxt.'</div></div>
                        '.$vidBtn.'
                    </div>
                  </div>';
    }
    $html .= '</div>';
    return $html;
}

function sortFormation($players) {
    $roles = ['G'=>1, 'D'=>2, 'M'=>3, 'F'=>4];
    usort($players, function($a, $b) use ($roles) { 
        $pA = strtoupper($a['position'][0] ?? 'M'); 
        $pB = strtoupper($b['position'][0] ?? 'M'); 
        return ($roles[$pA]??3) <=> ($roles[$pB]??3); 
    });
    return $players;
}
function sortLine($players) {
    usort($players, function($a, $b) { 
        $pA = $a['position']; $pB = $b['position']; 
        $wA = (strpos($pA,'R')!==false) ? 1 : ((strpos($pA,'L')!==false) ? 3 : 2); 
        $wB = (strpos($pB,'R')!==false) ? 1 : ((strpos($pB,'L')!==false) ? 3 : 2); 
        return $wA <=> $wB; 
    });
    return $players;
}

function renderPlayerOnPitch($p, $momID) {
    $img = $p['player']['image']; $num = $p['player']['player_number'];
    $name = $p['player']['short_title'] ?? $p['player']['title']; $full_name = $p['player']['title'];
    $rating = $p['rating'] ?? ''; $pid = $p['player']['row_id']; $pos = $p['position'];
    
    $isGoal = ($p['goal'] == 1);
    $isSub = ($p['substitute'] == 1);
    $isCaptain = ($p['captain'] == 1);
    $isYellow = ($p['yellow'] == 1);
    $isRed = ($p['red'] == 1);

    $numClass = $isCaptain ? 'p-num is-captain' : 'p-num';
    
    // استخدام FontAwesome في التشكيلة
    $subMarker = ''; if ($isSub) $subMarker = '<div class="sub-indicator-out"><i class="fa-solid fa-arrow-right-arrow-left"></i></div>';
    $goalMarker = ''; if ($isGoal) $goalMarker = '<div class="goal-indicator"><i class="fa-solid fa-futbol"></i></div>';
    
    $cardsHtml = '';
    if ($isRed || $isYellow) {
        $cardsHtml = '<div class="cards-container">';
        if($isRed) $cardsHtml .= '<div class="card-mini-fa red"><i class="fa-solid fa-square"></i></div>';
        if($isYellow) $cardsHtml .= '<div class="card-mini-fa yellow"><i class="fa-solid fa-square"></i></div>';
        $cardsHtml .= '</div>';
    }

    $starHtml = ''; if ($momID != 0 && $pid == $momID) $starHtml = '<div class="mom-star"><i class="fa-solid fa-star"></i></div>';

    $rateHtml = '';
    if ($rating) {
        $bg = '#f1c40f'; if ($rating >= 7.0) $bg = '#2ecc71'; if ($rating >= 8.0) $bg = '#3498db'; if ($rating < 6.0) $bg = '#e74c3c';
        $rateHtml = '<div class="p-rate" style="background:'.$bg.'">'.$rating.'</div>';
    }

    $slug = makeSlug($full_name);
    return '<a href="player.php?id='.$pid.'&slug='.$slug.'" class="p-unit click-effect"><div class="p-avatar-box"><img src="https://imgs.ysscores.com/player/48/'.$img.'" onerror="this.src=\'https://via.placeholder.com/48?text=P\'"><div class="'.$numClass.'">'.$num.'</div>'.$rateHtml.''.$subMarker.''.$starHtml.''.$goalMarker.''.$cardsHtml.'</div><div class="p-name-box">'.$name.'</div></a>';
}

function renderPitch($playersList, $formation, $momID) {
    if (empty($playersList)) return '';
    $gk = []; $field = [];
    foreach ($playersList as $p) { if (strpos($p['position'], 'G') !== false) $gk[] = $p; else $field[] = $p; }
    $field = sortFormation($field);
    if (!$formation) $formation = "4-4-2";
    $lines = array_reverse(explode('-', $formation));
    $html = '';
    foreach ($lines as $count) {
        $linePlayers = []; for ($i=0; $i<$count; $i++) { if(!empty($field)) $linePlayers[] = array_pop($field); }
        $linePlayers = sortLine($linePlayers);
        $html .= '<div class="pitch-line">'; foreach ($linePlayers as $p) { $html .= renderPlayerOnPitch($p, $momID); } $html .= '</div>';
    }
    if (!empty($field)) { $html .= '<div class="pitch-line">'; foreach ($field as $p) $html .= renderPlayerOnPitch($p, $momID); $html .= '</div>'; }
    $html .= '<div class="pitch-line gk-zone">'; foreach ($gk as $p) { $html .= renderPlayerOnPitch($p, $momID); } $html .= '</div>';
    return $html;
}

function renderPlayerCardList($list, $typeContext = 'absent') {
    if (empty($list)) return '';
    $html = '<div class="absentees-grid">';
    foreach ($list as $p) {
        $info = $p['player'];
        $icon = ''; $cls = 'absent-def'; $meta = ''; $ratingBadge = '';

        if($typeContext == 'absent') {
            $type = $p['type_name'] ?? ''; $meta = $type;
            if(strpos($type, 'مصاب') !== false) { $icon = 'fa-plus'; $cls = 'absent-inj'; }
            else { $icon = 'fa-user-slash'; }
        } 
        elseif($typeContext == 'played_sub') {
            $meta = isset($p['substitute_time']) ? $p['substitute_time']."'" : '';
            $icon = 'fa-arrow-right-arrow-left'; $cls = 'sub-in-icon'; 
            if(isset($p['rating'])) {
                $ratingBadge = '<div class="sub-rating-badge">'.$p['rating'].'</div>';
            }
        }
        else {
            $meta = $info['position'];
            $icon = 'fa-shirt'; $cls = 'absent-def';
        }
        
        $pid = $info['row_id'];
        $slug = makeSlug($info['title']);

        $html .= '<a href="player.php?id='.$pid.'&slug='.$slug.'" class="absent-card click-effect"><div class="ac-icon '.$cls.'"><i class="fa-solid '.$icon.'"></i></div><div class="ac-img-box"><img src="https://imgs.ysscores.com/player/48/'.$info['image'].'" onerror="this.src=\'https://via.placeholder.com/48?text=P\'"><span class="ac-num">'.$info['player_number'].'</span></div><div class="ac-info"><div class="ac-name">'.$info['title'].'</div><div class="ac-reason">'.$meta.'</div></div>'.$ratingBadge.'</a>';
    }
    $html .= '</div>';
    return $html;
}

// =================================================================================
// 4. التحميل الأولي
// =================================================================================
$apiKey = "BlackCode_Secret_2026";
// 1. Info API
$infoData = getApiData("https://yallalive24.com/api/match_info.php/$match_id?key=$apiKey");
if (!$infoData || !isset($infoData['source_data']['data'])) die("عفواً، فشل تحميل بيانات المباراة.");

$match = $infoData['source_data']['data'];
$videoLinks = $match['video_links'] ?? [];

// 2. Events API
$eventsData = getApiData("https://yallalive24.com/api/match_events.php/$match_id?key=$apiKey");
// ملاحظة: الـ JSON المقدم لقسم الأحداث هو قائمة مباريات وليس تفاصيل مباراة واحدة، 
// سنقوم بتهيئته كمصفوفة فارغة ما لم يحتوي الـ API على بيانات تفصيلية.
$events = []; // $eventsData['data']['data'] ?? []; 

$goalVideos = []; 
// (منطق استخراج فيديو الأهداف إذا توفرت في المصفوفة)

// 3. Lineup API
$lineupJson = getApiData("https://yallalive24.com/api/match_lineup.php/$match_id?key=$apiKey");
$lineupData = $lineupJson; 

// استخراج الفرق
$home = $match['home_team']; 
$away = $match['away_team']; 
$champ = $match['championship'];

$hID = $home['row_id']; 
$aID = $away['row_id'];

// استخراج التشكيلة من الهيكلة الجديدة
$homeLineup = $lineupData['lineup_data']['data']['lineup'][$hID]['lineup'] ?? [];
$awayLineup = $lineupData['lineup_data']['data']['lineup'][$aID]['lineup'] ?? [];

$homeSubsRaw = $lineupData['lineup_data']['data']['lineup'][$hID]['substitutions'] ?? [];
$awaySubsRaw = $lineupData['lineup_data']['data']['lineup'][$aID]['substitutions'] ?? [];

// تصنيف البدلاء
$homePlayedSubs = []; $homeBench = [];
foreach($homeSubsRaw as $sub) { if(isset($sub['substitute_time']) && $sub['substitute_time'] > 0) $homePlayedSubs[] = $sub; else $homeBench[] = $sub; }

$awayPlayedSubs = []; $awayBench = [];
foreach($awaySubsRaw as $sub) { if(isset($sub['substitute_time']) && $sub['substitute_time'] > 0) $awayPlayedSubs[] = $sub; else $awayBench[] = $sub; }

// المدربين
$homeCoach = $lineupData['lineup_data']['data'][0]['home_coach'] ?? null;
$awayCoach = $lineupData['lineup_data']['data'][0]['away_coach'] ?? null;
$homeForm = $lineupData['lineup_data']['data'][0]['home_formation'] ?? '4-4-2';
$awayForm = $lineupData['lineup_data']['data'][0]['away_formation'] ?? '4-4-2';

$referees = isset($match['referees']) ? [$match['referees']] : [];

$mTime = $match['match_timestamp']; 
$serverTime = time();
$dayName = date('l', $mTime);
$dayArMap = ['Saturday'=>'السبت','Sunday'=>'الأحد','Monday'=>'الاثنين','Tuesday'=>'الثلاثاء','Wednesday'=>'الأربعاء','Thursday'=>'الخميس','Friday'=>'الجمعة'];
$dayAr = $dayArMap[$dayName] ?? $dayName;
$dateStr = date('Y-m-d', $mTime);
$clockStr = date('h:i A', $mTime);
$clockStr = str_replace(['AM','PM'],['ص','م'], $clockStr);

$showVideoTab = (!empty($videoLinks) || !empty($goalVideos));
$matchMsg = $match['comment'] ?? '';
$momID = calculateManOfTheMatch($lineupData, $hID, $aID);

$timeLeft = $mTime - $serverTime;
$isExpectedLineup = ($match['status'] == 0 && $timeLeft > 3600);
$lineupBadgeText = $isExpectedLineup ? 'تشكيلة متوقعة' : 'تشكيلة رسمية';
$lineupBadgeClass = $isExpectedLineup ? 'lineup-badge-exp' : 'lineup-badge-off';

$timeLabel = '';
if($match['status'] == 0) {
    $diffDays = floor(($mTime - strtotime('today')) / 86400);
    if($diffDays == 1) $timeLabel = "غداً";
    elseif($diffDays == 2) $timeLabel = "بعد يومين";
    elseif($diffDays >= 30) $timeLabel = "بعد شهر";
    elseif($diffDays > 2) $timeLabel = "بعد $diffDays أيام";
}

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $home['title'] . ' ضد ' . $away['title']; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <style>
        :root {
            --bg-body: #000000;
            --bg-card: #1581e;
            --bg-light: #20232a;
            --color-primary: #00d2be;
            --color-accent: #e74c3c;
            --color-text: #ffffff;
            --color-muted: #949aa5;
            --border: 1px solid rgba(255,255,255,0.08);
            --color-home: #3498db;
            --color-away: #f39c12;
            --radius: 12px;
        }
        * { box-sizing: border-box; outline: none; -webkit-tap-highlight-color: transparent; }
        body { 
            margin: 0; padding: 0; background-color: var(--bg-body); color: var(--color-text); 
            font-family: 'Cairo', sans-serif; padding-bottom: 50px; 
            user-select: none; -webkit-user-select: none;
        }
        a { text-decoration: none; color: inherit; }
        ul { list-style: none; padding: 0; margin: 0; }

        /* HEADER */
        .header-section {
            position: relative; width: 100%; height: 280px;
            background-image: url('https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcT68ckmZbT5BTXZ17OjhfLH6DFMUeakjfVPMRwgna6twA&s=10');
            background-size: cover; background-position: center;
            border-radius: 0 0 30px 30px; overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5);
        }
        .header-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(to top, var(--bg-body) 10%, rgba(11,13,17,0.8) 50%, rgba(11,13,17,0.4) 100%);
            display: flex; flex-direction: column; align-items: center; justify-content: center; padding-top: 20px;
        }
        .champ-tag {
            background: rgba(255,255,255,0.1); backdrop-filter: blur(5px);
            padding: 5px 15px; border-radius: 20px; font-size: 11px; font-weight: 700; color: #ddd;
            display: flex; align-items: center; gap: 8px; border: 1px solid rgba(255,255,255,0.15); margin-bottom: 20px;
            text-decoration: none; cursor: pointer; transition: 0.2s;
        }
        .champ-tag:hover { background: rgba(255,255,255,0.2); }
        
        .score-board { display: flex; align-items: center; justify-content: space-between; width: 90%; max-width: 400px; }
        .team-unit { display: flex; flex-direction: column; align-items: center; width: 100px; text-shadow: 0 2px 5px rgba(0,0,0,1); }
        .team-logo { width: 65px; height: 65px; object-fit: contain; margin-bottom: 8px; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.5)); }
        .team-title { font-size: 12px; font-weight: 700; text-align: center; }
        
        .result-unit { display: flex; flex-direction: column; align-items: center; width: 140px; }
        .score-display { 
            display: flex; align-items: center; justify-content: center; gap: 10px;
            font-size: 36px; font-weight: 800; 
            text-shadow: 0 0 20px rgba(0,0,0,0.8); margin-bottom: 5px; 
            flex-direction: row; 
        }
        #sc-home { order: 1; } #sc-sep { order: 2; margin-top: -8px; } #sc-away { order: 3; }

        .timer-circle {
            width: 70px; height: 70px; border-radius: 50%; background: rgba(0,0,0,0.4);
            position: relative; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 0 15px rgba(0,0,0,0.5); margin-top: 5px;
        }
        .timer-progress {
            position: absolute; inset: 0; border-radius: 50%;
            background: conic-gradient(var(--color-primary) var(--deg, 0deg), rgba(255,255,255,0.05) 0deg);
            -webkit-mask: radial-gradient(transparent 60%, black 61%); mask: radial-gradient(transparent 60%, black 61%);
        }
        .timer-text { display: flex; flex-direction: column; align-items: center; z-index: 2; }
        .tm-val { font-size: 16px; font-weight: 800; line-height: 1; direction: ltr; }
        .tm-icon { font-size: 10px; color: var(--color-primary); margin-bottom: 2px; }
        .tm-sub { font-size: 9px; color: var(--color-accent); font-weight: 700; margin-top: 2px; }
        .ended-badge { background: rgba(255,255,255,0.2); padding: 5px 15px; border-radius: 10px; font-size: 12px; font-weight: 700; }
        
        .countdown-box {
            font-size: 18px; font-weight: 800; color: #fff; background: rgba(0,0,0,0.5);
            padding: 5px 15px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2);
            direction: ltr;
        }
        .time-label-badge { font-size: 14px; font-weight: 800; color: #fff; background: var(--color-primary); color: #000; padding: 6px 20px; border-radius: 20px; box-shadow: 0 0 10px var(--color-primary); }
        .pen-score-header { font-size: 12px; color: #aaa; margin-top: -5px; font-weight: 700; direction: ltr; }

        .notification-bar {
            width: 94%; max-width: 500px; margin: 10px auto;
            background: rgba(52, 152, 219, 0.15); border: 1px solid rgba(52, 152, 219, 0.5);
            border-radius: 20px; padding: 10px 15px;
            display: flex; align-items: center; justify-content: center; gap: 10px;
            color: #fff; font-size: 12px; font-weight: 600; text-align: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2); backdrop-filter: blur(5px);
        }
        .notification-bar.alert-danger { background: rgba(231, 76, 60, 0.15); border-color: rgba(231, 76, 60, 0.5); }
        .notification-bar.alert-danger i { color: #e74c3c; }

        .nav-tabs {
            display: flex; justify-content: center; gap: 5px; background: var(--bg-card);
            padding: 5px; margin: 10px auto 20px; width: 94%; max-width: 500px;
            border-radius: 15px; position: relative; z-index: 10;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3); border: var(--border);
        }
        .tab-item {
            flex: 1; text-align: center; padding: 10px 0; font-size: 12px; font-weight: 700;
            color: var(--color-muted); border-radius: 10px; cursor: pointer; transition: 0.3s; position: relative;
        }
        .tab-item.active { background: var(--bg-light); color: #fff; }
        .live-tag {
            position: absolute; top: -5px; left: 50%; transform: translateX(-50%);
            background: var(--color-accent); color: #fff; font-size: 8px; padding: 1px 6px;
            border-radius: 4px; font-weight: 800; box-shadow: 0 2px 4px rgba(0,0,0,0.3);
            animation: pulse 1.5s infinite;
        }
        @keyframes pulse { 50% { opacity: 0.6; } }

        .section-view { display: none; padding: 0 15px; max-width: 600px; margin: 0 auto; animation: fadeUp 0.3s ease; }
        .section-view.active { display: block; }
        @keyframes fadeUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .details-list { display: flex; flex-direction: column; gap: 8px; }
        .dt-row { display: flex; justify-content: space-between; align-items: center; background: var(--bg-card); padding: 12px 15px; border-radius: 10px; border: var(--border); }
        .dt-label { display: flex; align-items: center; gap: 10px; color: var(--color-muted); font-size: 12px; font-weight: 600; }
        .dt-label i { width: 20px; text-align: center; color: var(--color-primary); }
        .dt-val { font-size: 12px; font-weight: 700; color: #fff; }

        .channels-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 10px; }
        .channel-box { background: var(--bg-light); border: var(--border); border-radius: 10px; padding: 10px; display: flex; flex-direction: column; gap: 5px; align-items: center; text-align: center; }
        .ch-icon { width: 30px; height: 30px; background: rgba(255,255,255,0.05); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #aaa; }
        .ch-info { flex: 1; }
        .ch-name { font-size: 11px; font-weight: 700; margin-bottom: 2px; color: #fff; }
        .ch-mic { font-size: 10px; color: var(--color-muted); }

        .ref-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 15px; }
        .ref-box { background: var(--bg-card); padding: 10px; border-radius: 8px; border: var(--border); display: flex; align-items: center; gap: 10px; }
        .ref-ico { color: var(--color-primary); font-size: 14px; }
        
        .video-grid-container { display: flex; flex-direction: column; gap: 12px; }
        .video-card { display: flex; align-items: center; gap: 15px; background: var(--bg-card); padding: 15px; border-radius: 15px; border: var(--border); transition: 0.2s; position: relative; overflow: hidden; }
        .video-card:hover { transform: translateY(-2px); border-color: rgba(255,255,255,0.2); }
        .vid-card-highlight { border-right: 4px solid #f1c40f; } .vid-card-full { border-right: 4px solid var(--color-primary); } .vid-card-goal { border-right: 4px solid #e74c3c; }
        .vc-icon-box { width: 45px; height: 45px; background: rgba(255,255,255,0.05); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; color: #fff; }
        .vc-icon-box.goal { background: rgba(231, 76, 60, 0.1); color: #e74c3c; }
        .vc-content { flex: 1; }
        .vc-title { font-size: 13px; font-weight: 700; margin-bottom: 3px; }
        .vc-sub { font-size: 11px; color: var(--color-muted); }
        .vc-arrow { color: #555; font-size: 14px; }
        .vid-section-title { font-size: 12px; font-weight: 700; color: #aaa; margin: 15px 0 5px; padding-bottom: 5px; border-bottom: 1px solid #333; }
        .video-icon svg, .video-icon i { font-size: 18px; color: #3498db; }

        .timeline-box { position: relative; padding: 10px 0; }
        .timeline-box::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 2px; background: rgba(255,255,255,0.05); transform: translateX(-50%); }
        
        .start-end-match { display: flex; flex-direction: column; align-items: center; gap: 5px; margin: 20px 0; z-index: 5; position: relative; }
        .start-end-match i { font-size: 24px; color: #5a83ff; }
        .start-end-match .text { font-weight: 700; font-size: 12px; color: #5a83ff; background: rgba(90, 131, 255, 0.1); padding: 5px 15px; border-radius: 20px; }

        .locked-events-state { text-align: center; padding: 40px 20px; background: rgba(255,255,255,0.02); border-radius: 15px; border: 1px dashed #444; margin-top: 20px; }
        .les-icon { font-size: 30px; color: #666; margin-bottom: 15px; }
        .les-title { font-size: 14px; font-weight: 700; color: #ccc; margin-bottom: 5px; }
        .les-sub { font-size: 11px; color: #777; line-height: 1.5; }

        .event-item { display: flex; align-items: center; margin-bottom: 20px; position: relative; }
        .event-item.side-right { justify-content: flex-start; padding-right: 50%; } .event-item.side-left { justify-content: flex-end; padding-left: 50%; }
        .ev-time { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); width: 32px; height: 32px; background: var(--bg-body); border: 2px solid var(--border); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 800; color: #fff; z-index: 5; }
        .ev-bubble { background: var(--bg-card); padding: 10px; border-radius: 12px; border: var(--border); width: 90%; display: flex; align-items: center; gap: 10px; position: relative; }
        .event-item.side-right .ev-bubble { margin-left: 15px; border-right: 3px solid var(--color-home); } .event-item.side-left .ev-bubble { margin-right: 15px; flex-direction: row-reverse; text-align: left; border-left: 3px solid var(--color-away); }
        .ev-icon-wrapper { width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-size: 16px; }
        
        .ev-details { flex: 1; }
        .ev-title { font-size: 12px; font-weight: 700; color: #fff; }
        .ev-desc { font-size: 10px; color: var(--color-muted); }
        .txt-in { color: #2ecc71; display: block; font-size: 11px; } .txt-out { color: #e74c3c; display: block; font-size: 10px; }
        
        .evt-goal { color: #2ecc71; border-color: #2ecc71 !important; }
        .evt-card.yellow { color: #f1c40f; border-color: #f1c40f !important; }
        .evt-card.red { color: #e74c3c; border-color: #e74c3c !important; }
        .evt-sub { color: #3498db; border-color: #3498db !important; }
        .evt-var { color: #e74c3c; border-color: #e74c3c !important; }

        .lineup-toggle { display: flex; background: var(--bg-card); border-radius: 10px; padding: 4px; margin-bottom: 15px; }
        .l-btn { flex: 1; text-align: center; padding: 8px; font-size: 12px; font-weight: 700; color: #777; border-radius: 8px; cursor: pointer; }
        .l-btn.active { background: var(--bg-light); color: #fff; }
        
        .lineup-status-header { text-align: center; margin-bottom: 15px; }
        .lineup-badge-exp { display: inline-block; background: rgba(243, 156, 18, 0.2); color: #f39c12; border: 1px solid rgba(243, 156, 18, 0.5); padding: 5px 15px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .lineup-badge-off { display: inline-block; background: rgba(46, 204, 113, 0.2); color: #2ecc71; border: 1px solid rgba(46, 204, 113, 0.5); padding: 5px 15px; border-radius: 20px; font-size: 11px; font-weight: 700; }

        .pitch-container { position: relative; width: 100%; height: 620px; background: url('https://www.ysscores.com/images/lineup-bg.png') no-repeat center center; background-size: cover; border-radius: 15px; border: 2px solid #333; display: flex; flex-direction: column; justify-content: space-evenly; padding: 20px 0; overflow: hidden; margin-bottom: 20px; }
        .pitch-line { display: flex; justify-content: space-around; width: 100%; z-index: 2; align-items: center; }
        .p-unit { display: flex; flex-direction: column; align-items: center; width: 60px; text-align: center; cursor: pointer; position: relative; }
        .p-avatar-box { position: relative; width: 45px; height: 45px; margin-bottom: 4px; }
        .p-avatar-box img { width: 100%; height: 100%; border-radius: 50%; border: 2px solid #fff; object-fit: cover; }
        
        .p-num { position: absolute; top: -2px; left: -5px; background: #333; color: #fff; width: 16px; height: 16px; font-size: 9px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 1px solid #777; z-index: 10; }
        .p-num.is-captain { background: #f39c12; color: #000; border-color: #e67e22; font-weight: 800; }
        .p-rate { position: absolute; bottom: -3px; right: -5px; color: #fff; font-size: 8px; font-weight: 800; padding: 1px 4px; border-radius: 4px; border: 1px solid #fff; z-index: 10; }
        .p-name-box { font-size: 10px; color: #fff; font-weight: 700; background: rgba(0,0,0,0.5); padding: 1px 5px; border-radius: 4px; white-space: nowrap; max-width: 100%; overflow: hidden; text-overflow: ellipsis; }
        
        /* FontAwesome Icons in Lineup */
        .sub-indicator-out { position: absolute; top: 0; right: -8px; z-index: 12; width: 14px; height: 17px; color: #e74c3c; font-size: 12px; }
        .goal-indicator { position: absolute; top: 12px; left: -8px; z-index: 12; width: 14px; height: 14px; color: #2ecc71; font-size: 12px; }
        
        .card-mini-fa { width: 10px; height: 14px; font-size: 10px; } 
        .card-mini-fa.yellow { color: #f1c40f; } .card-mini-fa.red { color: #e74c3c; }

        .mom-star { position: absolute; top: -12px; right: 12px; color: gold; font-size: 12px; filter: drop-shadow(0 0 2px black); animation: spinStar 3s infinite linear; z-index: 15; }
        .cards-container { position: absolute; top: -5px; left: 10px; display: flex; flex-direction: column; gap: 1px; z-index: 12; }
        
        @keyframes spinStar { 0% {transform: rotate(0deg);} 100% {transform: rotate(360deg);} }

        .list-header { font-size: 12px; font-weight: 700; color: #aaa; margin: 20px 0 10px; border-right: 3px solid var(--color-primary); padding-right: 8px; }
        
        .coach-card { background: var(--bg-card); padding: 12px; border-radius: 12px; display: flex; align-items: center; gap: 15px; border: var(--border); margin-bottom: 20px; }
        .coach-img { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid #333; }
        .coach-info h4 { margin: 0; font-size: 14px; color: #fff; } .coach-info span { font-size: 11px; color: #777; }

        .absentees-grid { display: grid; grid-template-columns: 1fr; gap: 8px; }
        .absent-card { background: var(--bg-card); border-radius: 10px; border: var(--border); padding: 10px; display: flex; align-items: center; gap: 12px; position: relative; }
        .ac-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 14px; }
        .absent-inj { background: rgba(231, 76, 60, 0.15); color: #e74c3c; } .absent-def { background: rgba(255, 255, 255, 0.05); color: #ccc; }
        .sub-in-icon { background: rgba(46, 204, 113, 0.1); width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #2ecc71; }

        .ac-img-box { position: relative; width: 35px; height: 35px; } .ac-img-box img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .ac-num { position: absolute; top: -3px; left: -3px; background: #333; color: #fff; font-size: 8px; width: 14px; height: 14px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 1px solid #777; }
        .ac-info { flex: 1; } .ac-name { font-size: 12px; font-weight: 700; color: #fff; } .ac-reason { font-size: 10px; color: var(--color-muted); }
        .sub-rating-badge { background: #f1c40f; color: #000; font-weight: 800; font-size: 10px; padding: 2px 6px; border-radius: 6px; }

        .empty-state { text-align: center; padding: 40px; color: #666; background: rgba(255,255,255,0.02); border-radius: 15px; margin-top: 10px; border: 1px dashed #444; }
        .empty-state i { font-size: 30px; margin-bottom: 10px; opacity: 0.5; }

        .click-effect { transition: transform 0.1s; cursor: pointer; } .click-effect:active { transform: scale(0.96); opacity: 0.8; }
    </style>
</head>
<body>

<script>
    document.addEventListener('contextmenu', event => event.preventDefault());
</script>

<div class="header-section">
    <div class="header-overlay">
        <?php 
        $champSlug = makeSlug($champ['title']);
        ?>
        <a href="championship.php?id=<?php echo $champ['id']; ?>&slug=<?php echo $champSlug; ?>" class="champ-tag">
            <img src="https://imgs.ysscores.com/championship/48/<?php echo $champ['image']; ?>" width="14" style="filter: brightness(0) invert(1);">
            <?php echo $champ['title']; ?>
        </a>
        
        <div class="score-board">
            <a href="team.php?id=<?php echo $hID; ?>&slug=<?php echo makeSlug($home['title']); ?>" class="team-unit"><img src="https://imgs.ysscores.com/teams/64/<?php echo $home['image']; ?>" class="team-logo"><div class="team-title"><?php echo $home['title']; ?></div></a>
            <div class="result-unit" id="match-meta" data-status="<?php echo $match['status']; ?>" data-start="<?php echo $match['match_timestamp']; ?>" data-ht="<?php echo $match['ht_time']; ?>" data-server="<?php echo $serverTime; ?>">
                 <div class="score-display" id="score-box" style="display: <?php echo ($match['status'] == 0) ? 'none' : 'flex'; ?>;"><span id="sc-home"><?php echo $match['home_scores']; ?></span><span id="sc-sep">-</span><span id="sc-away"><?php echo $match['away_scores']; ?></span></div>
                 <div id="countdown-box" class="countdown-box" style="display: <?php echo ($match['status'] == 0 && empty($timeLabel)) ? 'block' : 'none'; ?>;">00:00:00</div>
                 <?php if(!empty($timeLabel)): ?><div class="time-label-badge"><?php echo $timeLabel; ?></div><?php endif; ?>
                 <div id="status-container">
                    <?php 
                    $status = $match['status'];
                    if($status == 4 || $status == 13 || $status == 14 || $status == 15 || $status == 11): 
                        $badgeTxt = 'انتهت المباراة'; if($status == 13) $badgeTxt = 'مؤجلة'; if($status == 14 || $status == 15) $badgeTxt = 'ملغاة';
                    ?>
                        <div class="ended-badge"><?php echo $badgeTxt; ?></div>
                    <?php elseif($status == 0): ?>
                        <div class="ended-badge" id="start-time-badge"><?php echo $clockStr; ?></div>
                    <?php else: ?>
                        <div class="timer-circle"><div class="timer-progress" id="timer-prog"></div><div class="timer-text"><div class="tm-icon"><i class="fa-solid fa-futbol"></i></div><div class="tm-val" id="tm-val">0'</div><div class="tm-sub" id="tm-sub">LIVE</div></div></div>
                    <?php endif; ?>
                 </div>
            </div>
            <a href="team.php?id=<?php echo $aID; ?>&slug=<?php echo makeSlug($away['title']); ?>" class="team-unit"><img src="https://imgs.ysscores.com/teams/64/<?php echo $away['image']; ?>" class="team-logo"><div class="team-title"><?php echo $away['title']; ?></div></a>
        </div>
    </div>
</div>

<div id="notif-bar" class="notification-bar" style="display:none;"></div>

<div class="nav-tabs">
    <div class="tab-item active click-effect" onclick="setTab('details', this)">التفاصيل</div>
    <?php if($showVideoTab): ?>
    <div class="tab-item click-effect" onclick="setTab('videos', this)">فيديو <span class="live-tag">Live</span></div>
    <?php endif; ?>
    <div class="tab-item click-effect" onclick="setTab('events', this)">الأحداث</div>
    <div class="tab-item click-effect" onclick="setTab('lineup', this)">التشكيلة</div>
</div>

<!-- 1. Details -->
<div id="details" class="section-view active">
    <div class="details-list">
        <div class="dt-row click-effect">
            <div class="dt-label"><i class="fa-solid fa-trophy"></i> البطولة</div>
            <div class="dt-val">
                <a href="championship.php?id=<?php echo $champ['id']; ?>&slug=<?php echo $champSlug; ?>" style="text-decoration:none; color:inherit;">
                    <?php echo $champ['title']; ?>
                </a>
            </div>
        </div>
        
        <?php if(!empty($match['round'])): ?><div class="dt-row click-effect"><div class="dt-label"><i class="fa-solid fa-layer-group"></i> الجولة</div><div class="dt-val"><?php echo $match['round']; ?></div></div><?php endif; ?>
        <div class="dt-row click-effect"><div class="dt-label"><i class="fa-regular fa-calendar"></i> التاريخ</div><div class="dt-val"><?php echo $dayAr . ' ' . $dateStr; ?></div></div>
        <div class="dt-row click-effect"><div class="dt-label"><i class="fa-regular fa-clock"></i> التوقيت</div><div class="dt-val" dir="ltr"><?php echo $clockStr; ?></div></div>
        <div class="dt-row click-effect">
            <div class="dt-label"><i class="fa-solid fa-location-dot"></i> الملعب</div>
            <div class="dt-val">
                <a href="stadium.php?id=<?php echo $match['Stadium_id'] ?? 0; ?>&slug=<?php echo makeSlug($match['Stadium'] ?? ''); ?>">
                    <?php echo $match['Stadium'] ?? 'غير محدد'; ?>
                </a>
            </div>
        </div>
    </div>
    <div id="channels-wrapper"><?php echo renderChannelsSection($match['channel_commm'] ?? []); ?></div>
    <?php if(!empty($referees)): ?>
    <div class="list-header">طاقم التحكيم</div>
    <div class="ref-grid">
        <?php foreach($referees as $rf): 
            $refSlug = makeSlug($rf['title']);
        ?>
        <a href="referee.php?id=<?php echo $rf['id']; ?>&slug=<?php echo $refSlug; ?>" class="ref-box click-effect"><div class="ref-ico"><i class="fa-solid fa-user-tie"></i></div><div><div style="font-size:11px;font-weight:700;"><?php echo $rf['title']; ?></div><div style="font-size:10px;color:#888;"><?php echo $rf['referee_type']; ?></div></div></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- 2. Videos -->
<div id="videos" class="section-view"><?php echo renderVideoSection($videoLinks, $goalVideos); ?></div>

<!-- 3. Events -->
<div id="events" class="section-view"><div id="events-wrapper"><?php echo renderEventsTimeline($events, $hID, $match['status'], null, $hID, $aID); ?></div></div>

<!-- 4. Lineup -->
<div id="lineup" class="section-view">
    <div class="lineup-toggle">
        <div class="l-btn active click-effect" onclick="toggleLineup('home')"><?php echo $home['title']; ?></div>
        <div class="l-btn click-effect" onclick="toggleLineup('away')"><?php echo $away['title']; ?></div>
    </div>
    
    <?php if(!empty($homeLineup) || !empty($awayLineup)): ?>
    <div class="lineup-status-header"><div class="<?php echo $lineupBadgeClass; ?>"><?php echo $lineupBadgeText; ?></div></div>
    <?php endif; ?>

    <!-- Home Lineup -->
    <div id="lineup-h" style="display:block;">
        <?php if(empty($homeLineup)): ?>
            <div class="empty-state"><i class="fa-solid fa-shirt"></i><p>التشكيلة غير متوفرة</p></div>
        <?php else: ?>
            <div class="pitch-container">
                <div style="position:absolute;bottom:10px;left:10px;background:#fff;color:#000;padding:2px 8px;border-radius:10px;font-weight:800;font-size:10px;z-index:5;box-shadow:0 2px 5px rgba(0,0,0,0.5);"><?php echo $homeForm; ?></div>
                <?php echo renderPitch($homeLineup, $homeForm, $momID); ?>
            </div>
            
            <?php if($homeCoach): ?>
            <div class="coach-card">
                <img src="https://imgs.ysscores.com/coach/48/<?php echo $homeCoach['image']; ?>" class="coach-img" onerror="this.src='https://via.placeholder.com/50?text=C'">
                <div class="coach-info"><h4><?php echo $homeCoach['title']; ?></h4><span>المدرب</span></div>
            </div>
            <?php endif; ?>
            
            <?php if(!empty($homePlayedSubs)): ?>
            <div class="list-header">التبديلات</div>
            <?php echo renderPlayerCardList($homePlayedSubs, 'played_sub'); ?>
            <?php endif; ?>
            
            <?php if(!empty($homeBench)): ?>
            <div class="list-header">مقاعد البدلاء</div>
            <?php echo renderPlayerCardList($homeBench, 'bench'); ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Away Lineup -->
    <div id="lineup-a" style="display:none;">
        <?php if(empty($awayLineup)): ?>
            <div class="empty-state"><i class="fa-solid fa-shirt"></i><p>التشكيلة غير متوفرة</p></div>
        <?php else: ?>
            <div class="pitch-container">
                <div style="position:absolute;bottom:10px;left:10px;background:#fff;color:#000;padding:2px 8px;border-radius:10px;font-weight:800;font-size:10px;z-index:5;box-shadow:0 2px 5px rgba(0,0,0,0.5);"><?php echo $awayForm; ?></div>
                <?php echo renderPitch($awayLineup, $awayForm, $momID); ?>
            </div>
            
            <?php if($awayCoach): ?>
            <div class="coach-card">
                <img src="https://imgs.ysscores.com/coach/48/<?php echo $awayCoach['image']; ?>" class="coach-img" onerror="this.src='https://via.placeholder.com/50?text=C'">
                <div class="coach-info"><h4><?php echo $awayCoach['title']; ?></h4><span>المدرب</span></div>
            </div>
            <?php endif; ?>
            
            <?php if(!empty($awayPlayedSubs)): ?>
            <div class="list-header">التبديلات</div>
            <?php echo renderPlayerCardList($awayPlayedSubs, 'played_sub'); ?>
            <?php endif; ?>
            
            <?php if(!empty($awayBench)): ?>
            <div class="list-header">مقاعد البدلاء</div>
            <?php echo renderPlayerCardList($awayBench, 'bench'); ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
    function setTab(name, btn) {
        document.querySelectorAll('.section-view').forEach(s => s.classList.remove('active'));
        document.querySelectorAll('.tab-item').forEach(t => t.classList.remove('active'));
        document.getElementById(name).classList.add('active');
        btn.classList.add('active');
    }
    function toggleLineup(side) {
        document.querySelectorAll('.l-btn').forEach(b => b.classList.remove('active'));
        document.getElementById('lineup-h').style.display = 'none';
        document.getElementById('lineup-a').style.display = 'none';
        if(side === 'home') {
            document.querySelector('.l-btn:nth-child(1)').classList.add('active');
            document.getElementById('lineup-h').style.display = 'block';
        } else {
            document.querySelector('.l-btn:nth-child(2)').classList.add('active');
            document.getElementById('lineup-a').style.display = 'block';
        }
    }

    const meta = document.getElementById('match-meta');
    const notifBar = document.getElementById('notif-bar');
    const scoreBox = document.getElementById('score-box');
    const countdownBox = document.getElementById('countdown-box');
    
    const initMsg = "<?php echo addslashes($matchMsg); ?>";
    if(initMsg) {
        notifBar.innerHTML = '<i class="fa-solid fa-circle-info"></i> ' + initMsg;
        notifBar.style.display = 'flex';
        if(initMsg.includes('إلغاء') || initMsg.includes('تأجيل')) notifBar.classList.add('alert-danger');
    }

    let matchStartTime = parseInt(meta.getAttribute('data-start'));
    let serverTime = parseInt(meta.getAttribute('data-server'));
    let clientTime = Math.floor(Date.now() / 1000);
    let timeOffset = serverTime - clientTime;

    function startCountdown() {
        let now = Math.floor(Date.now() / 1000) + timeOffset;
        let diff = matchStartTime - now;
        if (diff > 0) {
            let h = Math.floor(diff / 3600); let m = Math.floor((diff % 3600) / 60); let s = Math.floor(diff % 60);
            h = h < 10 ? "0" + h : h; m = m < 10 ? "0" + m : m; s = s < 10 ? "0" + s : s;
            countdownBox.innerText = h + ":" + m + ":" + s;
        } else {
            countdownBox.style.display = 'none';
            scoreBox.style.display = 'flex';
        }
    }

    function updateClock() {
        if(!meta) return;
        let st = parseInt(meta.getAttribute('data-status'));
        let cont = document.getElementById('status-container');
        
        if (st === 0) { 
            if(countdownBox.style.display !== 'none') startCountdown(); 
            return; 
        } else {
            if(countdownBox.style.display !== 'none') { countdownBox.style.display = 'none'; scoreBox.style.display = 'flex'; }
        }

        if (st === 13 || st === 14 || st === 15 || st === 4 || st === 11) return;

        let start = parseInt(meta.getAttribute('data-start'));
        let ht = parseInt(meta.getAttribute('data-ht'));
        let now = Math.floor(Date.now() / 1000);
        let min = 0;
        let isBreak = false;
        
        if(st === 1) { min = Math.floor((now - start)/60) + 1; if(min > 45) min = 45; } 
        else if (st === 2) { min = 45; isBreak = true; } 
        else if (st === 3) { min = Math.floor((now - ht)/60) + 46; if(min > 90) min = 90; } 
        else if (st === 5) { min = Math.floor((now - ht)/60) + 91; } 
        else if (st === 6) { min = 105; isBreak = true; } 
        else if (st === 7) { min = Math.floor((now - ht)/60) + 106; } 
        else if (st === 8 || st === 9) { min = 120; isBreak = true; }
        
        let html = '<div class="timer-circle"><div class="timer-progress" id="timer-prog"></div><div class="timer-text"><div class="tm-icon"><i class="fa-solid fa-futbol"></i></div><div class="tm-val">'+min+'\'</div><div class="tm-sub">'+(isBreak?'استراحة':'LIVE')+'</div></div></div>';
        cont.innerHTML = html;
        let perc = (min / 90) * 360; if(min > 90) perc = 360;
        const prog = document.getElementById('timer-prog'); if(prog) prog.style.setProperty('--deg', perc + 'deg');
    }

    setInterval(() => {
        let st = parseInt(meta.getAttribute('data-status'));
        if(st === 4 || st === 14 || st === 15 || st === 11) return;

        fetch('?id=<?php echo $match_id; ?>&action=refresh')
        .then(r => r.json())
        .then(d => {
            document.getElementById('sc-home').innerText = d.home_score;
            document.getElementById('sc-away').innerText = d.away_score;
            meta.setAttribute('data-status', d.status);
            meta.setAttribute('data-ht', d.ht_time);
            
            let status = d.status;
            if (status === 13 || status === 14 || status === 15 || status === 4 || status === 11) {
                let txt = 'انتهت المباراة'; if(status === 13) txt = 'مؤجلة'; if(status === 14 || status === 15) txt = 'ملغاة';
                document.getElementById('status-container').innerHTML = '<div class="ended-badge">'+txt+'</div>';
            }
            if (d.comment) {
                notifBar.innerHTML = '<i class="fa-solid fa-circle-info"></i> ' + d.comment;
                notifBar.style.display = 'flex';
                 if(d.comment.includes('إلغاء') || d.comment.includes('تأجيل')) notifBar.classList.add('alert-danger');
            } else { notifBar.style.display = 'none'; }

            document.getElementById('events-wrapper').innerHTML = d.events_html;
            document.getElementById('channels-wrapper').innerHTML = d.channels_html;
            const vDiv = document.getElementById('videos'); if(vDiv && d.videos_html) vDiv.innerHTML = d.videos_html;
            updateClock();
        });
    }, 15000);

    setInterval(updateClock, 1000);
    updateClock();
</script>

</body>
</html>
<?php
/**
 * ============================================================
 *  PHP 文件管理器（单文件版）v2.0
 * ------------------------------------------------------------
 *  部署方法：
 *    1. 将本文件(index.php)放到网站任意目录下，如 /admin/
 *    2. 浏览器访问它，首次使用会要求设置管理密码
 *       （密码加密后保存在同目录 fm_config.php 中）
 *    3. 登录后即可：浏览 / 查看 / 编辑 / 上传 / 新建文件夹 /
 *       重命名 / 删除 / 下载
 *
 *  环境要求：PHP 7.3+（兼容 PHP 8.x）
 *
 *  安全特性：
 *    - 密码使用 password_hash 加密存储，绝不明文
 *    - 所有写操作均带 CSRF Token 校验
 *    - 用户路径严格限制在本目录内（防目录穿越）
 *    - 登录失败延迟响应，增加爆破成本
 *
 *  提示：删除 fm_config.php，或仅删除其中的 hash 行，重新访问即可重新初始化密码（仅删 hash 行时其余配置保留）。
 * ============================================================
 */

define('FM_TITLE', '文件管理器');
define('FM_VERSION', '2.0.0');
define('FM_BUILD', '20261219-1797645556');   // 构建标记：页面源码中可核对服务器上的文件版本（格式：日期-Unix秒）
define('FM_CONFIG', __DIR__ . '/fm_config.php');   // 配置文件（自动生成）
define('FM_MAX_TEXT_SIZE', 2 * 1024 * 1024);       // 2MB：在线查看/编辑的大小上限
define('FM_TEXT_EXTS', 'php,phtml,txt,md,markdown,json,js,mjs,cjs,ts,jsx,tsx,css,scss,less,sass,html,htm,xhtml,xml,xsl,yml,yaml,ini,env,log,csv,tsv,sql,sh,bash,bat,cmd,py,rb,go,java,c,h,cpp,hpp,cs,rs,swift,kt,lua,pl,conf,cfg,htaccess,gitignore,gitattributes,editorconfig,lock,svg,vue,toml,properties,diff,patch');
define('FM_IMAGE_EXTS', 'jpg,jpeg,png,gif,webp,bmp,ico,avif,cur');
define('FM_HIDE_CORE', true);  // 在文件列表中隐藏管理器本体与配置文件
define('FM_HIDE_DEFAULT', '.htaccess,.user.ini,.well-known,.fm_lock,.fm_lock.php,.fm_log.php,.fm_log.jsonl,.trash,css,js,password*.php');  // 内置默认屏蔽列表（逗号分隔，支持 * 通配；可在账号设置追加）
define('FM_WRITE_BLOCK_DEFAULT', '.htaccess,.user.ini,.htpasswd,.htgroup');   // 写路径禁止的文件名（服务器配置类点文件）
define('FM_EXTRACT_MAX_FILES', 5000);           // 单次解压最多条目数
define('FM_EXTRACT_MAX_BYTES', 536870912);      // 单次解压最多字节数（512MB）
define('FM_IDLE_TIMEOUT', 43200);   // 闲置自动登出默认时长（秒）：12 小时；可在设置面板自定义，最长 30 天，0 = 关闭
define('FM_SEARCH_LIMIT', 200);    // 递归搜索最多返回结果数
define('FM_THUMB_MAX', 524288);    // 列表显示缩略图的图片大小上限（512KB）
define('FM_LOG_HDR', '<?php http_response_code(404); exit; __halt_compiler();');   // 日志首行防直链桩：直接敲 URL 返回 404，不吐数据
define('FM_LOCK_HDR', '<?php http_response_code(404); exit; __halt_compiler();');  // 登录锁文件首行防直链桩
define('FM_TOTP_TRUST_DEFAULT', 7 * 86400);   // 两步验证默认信任时长：7 天
define('FM_TOTP_TRUST_MAX', 365 * 86400);     // 两步验证信任时长上限：365 天

error_reporting(E_ALL);
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Shanghai');
if (function_exists('mb_internal_encoding')) mb_internal_encoding('UTF-8');

if (session_status() === PHP_SESSION_NONE) {
    /* Cookie 作用域收窄到管理器所在目录；HTTPS 下自动加 secure 标记 */
    $__p = fm_cookie_path();
    session_name('FMSESSID');
    session_set_cookie_params(array(
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'path'     => $__p,
    ));
    session_start();
}

/* ============================================================
 *  通用工具函数
 * ========================================================== */

/** 管理器目录对应的 Cookie 路径（会话 Cookie 与两步验证信任 Cookie 共用） */
function fm_cookie_path() {
    $sn = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '';
    $p  = '/';
    if ($sn !== '' && basename($sn) === 'index.php') {
        $d = rtrim(str_replace('\\', '/', dirname($sn)), '/');
        $p = ($d === '' ? '' : $d) . '/';
    }
    return $p;
}

/** HTML 转义输出 */
function fm_e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 内联 SVG 图标（data URI，无需外部图标文件） */
function fm_favicon_svg() {
    /* 扁平化文档图标：纯色蓝底 + 白色文档 + 浅蓝折角，无渐变、无阴影、无凸起造型 */
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
         . '<rect width="64" height="64" rx="14" fill="#2563eb"/>'
         . '<path d="M22 13h14.5L46 22.5V48a4 4 0 0 1-4 4H22a4 4 0 0 1-4-4V17a4 4 0 0 1 4-4z" fill="#ffffff"/>'
         . '<path d="M36.5 13v7.5a2 2 0 0 0 2 2H46z" fill="#93c5fd"/>'
         . '<path d="M25 31.5h14M25 37.5h14M25 43.5h9" stroke="#2563eb" stroke-width="3" stroke-linecap="round"/>'
         . '</svg>';
}

function fm_favicon() {
    static $uri = null;
    if ($uri === null) {
        $uri = 'data:image/svg+xml,' . rawurlencode(fm_favicon_svg());
    }
    return $uri;
}

/** 生成可安全放进 JS 的字符串字面量（非法 UTF-8 用替代符，不用 false） */
function fm_js($s) {
    return json_encode((string)$s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
}

/** 读取配置（fm_config.php），未初始化时返回 null */
function fm_config() {
    static $cfg = null, $loaded = false;
    if (!$loaded) {
        $loaded = true;
        $cfg = null;
        if (is_file(FM_CONFIG)) {
            $data = @include FM_CONFIG;
            if (is_array($data) && !empty($data['hash'])) $cfg = $data;
        }
    }
    return $cfg;
}

/** 写入配置 */
function fm_save_config($cfg) {
    $code = "<?php\n/* 文件管理器配置（自动生成）。删除本文件、或仅删除下方 hash 行，均可重新初始化管理密码（仅删 hash 行时其余配置保留）。 */\nreturn " . var_export($cfg, true) . ";\n";
    $ok = @file_put_contents(FM_CONFIG, $code, LOCK_EX) !== false;
    if ($ok) {
        clearstatcache(true, FM_CONFIG);
        if (function_exists('opcache_invalidate')) @opcache_invalidate(FM_CONFIG, true);
    }
    return $ok;
}

/**
 * 登录防爆破：轻量文件计数器
 * 连续失败超过 5 次（即第 6 次失败起）临时锁定（递增，最长 5 分钟）；10 分钟无失败自动衰减；登录成功即清除
 * 返回值：-1 = 锁定中；其他 = 当前连续失败次数
 */
function fm_client_ip() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    return $ip !== '' ? $ip : 'unknown';
}

/** 读取按 IP 隔离的登录失败计数表 */
function fm_login_lock_map($file) {
    $map = array();
    if (!is_file($file)) return $map;
    $raw = (string)@file_get_contents($file);
    $bp  = strpos($raw, '{');
    $d   = $bp !== false ? @json_decode(substr($raw, $bp), true) : null;
    if (!is_array($d)) return $map;
    /* 旧版为全局单条记录 {fails,until,ts}，直接忽略，让新规则重新计数 */
    if (isset($d['fails']) || isset($d['until'])) return array();
    return $d;
}

function fm_login_lock($record = false) {
    $file = __DIR__ . '/.fm_lock.php';
    $now = time();
    $key = md5(fm_client_ip());
    $map = fm_login_lock_map($file);
    /* 清理 24 小时前的过期记录 */
    foreach ($map as $k => $v) {
        if (!is_array($v)) { unset($map[$k]); continue; }
        $ts = isset($v['ts']) ? (int)$v['ts'] : 0;
        $until = isset($v['until']) ? (int)$v['until'] : 0;
        if ($ts && $now - $ts > 86400 && $until < $now) unset($map[$k]);
    }
    $e = isset($map[$key]) && is_array($map[$key]) ? $map[$key] : array('fails' => 0, 'until' => 0, 'ts' => 0);
    $fails = isset($e['fails']) ? (int)$e['fails'] : 0;
    $until = isset($e['until']) ? (int)$e['until'] : 0;
    $ts    = isset($e['ts'])    ? (int)$e['ts']    : 0;
    if ($until >= $now) return -1;                 // 当前 IP 锁定中
    if ($ts && $now - $ts > 600) $fails = 0;       // 10 分钟无失败则重新计数
    if (!$record) return $fails;
    $fails++;
    $until = 0;
    if ($fails > 5 && $fails <= 10) {
        $until = $now + min(300, 60 * ($fails - 5));   // 超过 5 次才锁定：第 6 次失败锁 60 秒，递增封顶 5 分钟
    } elseif ($fails > 10) {
        $fails = 10;
        $until = $now + 300;
    }
    $map[$key] = array('fails' => $fails, 'until' => $until, 'ts' => $now, 'ip' => fm_client_ip());
    @file_put_contents($file, FM_LOCK_HDR . "\n" . json_encode($map, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $fails;
}

/** 登录成功后清除当前 IP 的失败计数 */
function fm_login_clear() {
    $file = __DIR__ . '/.fm_lock.php';
    $map = fm_login_lock_map($file);
    unset($map[md5(fm_client_ip())]);
    if (count($map)) {
        @file_put_contents($file, FM_LOCK_HDR . "\n" . json_encode($map, JSON_UNESCAPED_UNICODE), LOCK_EX);
    } else {
        @unlink($file);
    }
    @unlink(__DIR__ . '/.fm_lock');   // 兼容旧文件
}

/** 闪存消息（写） */
function fm_flash($msg, $type = 'ok') {
    $_SESSION['fm_flash'] = array('msg' => $msg, 'type' => $type);
}

/** 闪存消息（读并清除） */
function fm_take_flash() {
    $f = isset($_SESSION['fm_flash']) ? $_SESSION['fm_flash'] : null;
    unset($_SESSION['fm_flash']);
    return $f;
}

/** 管理器自身 URL 路径（不含查询参数），如 / 或 /admin/ */
function fm_self() {
    static $self = null;
    if ($self === null) {
        $s = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/';
        if ($s === '') $s = '/';
        if (basename($s) === 'index.php') {
            $d = str_replace('\\', '/', dirname($s));
            $self = rtrim($d, '/') . '/';
            if ($self === '//') $self = '/';
        } else {
            $self = $s;
        }
    }
    return $self;
}

function fm_redirect($url = null) {
    if ($url === null) $url = fm_self();
    header('Location: ' . $url);
    exit;
}

/** CSRF Token（获取） */
function fm_csrf_token() {
    if (empty($_SESSION['fm_csrf'])) {
        $_SESSION['fm_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['fm_csrf'];
}

/** CSRF 校验（失败直接终止） */
function fm_verify_csrf() {
    $t = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    if (!hash_equals(fm_csrf_token(), $t)) {
        fm_flash('安全校验失败（CSRF），请重试', 'err');
        fm_redirect();
    }
}

/** 是否已登录（含会话令牌校验：改密码后其它会话立即失效） */
function fm_is_authed() {
    if (empty($_SESSION['fm_auth'])) return false;
    $sk = fm_sesskey();
    if ($sk === '') return true;              /* 配置不可写：不阻断登录 */
    if (empty($_SESSION['fm_skey'])) {        /* 升级后首个请求：采纳当前会话，免强制重登 */
        $_SESSION['fm_skey'] = $sk;
        return true;
    }
    return hash_equals($sk, (string)$_SESSION['fm_skey']);
}

/** 会话令牌（存在 fm_config，改密码/用户名时重新生成 → 使所有其它会话失效） */
function fm_sesskey() {
    static $sk = null;
    if ($sk !== null) return $sk;                 /* 单次请求内固定，避免重复生成 */
    $cfg = fm_config();
    if ($cfg === null) { $sk = ''; return $sk; }
    if (empty($cfg['sesskey']) || !is_string($cfg['sesskey'])) {
        $cfg['sesskey'] = bin2hex(random_bytes(16));
        if (!fm_save_config($cfg)) { $sk = ''; return $sk; }
    }
    $sk = (string)$cfg['sesskey'];
    return $sk;
}

/** 用户名校验：2-32 字符，去除控制字符 */
function fm_safe_username($s) {
    $s = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', (string)$s));
    if ($s === '' || strlen($s) < 2 || strlen($s) > 32) return '';
    return $s;
}

/** 当前登录用户名（兼容旧配置文件：无用户名时默认 admin） */
function fm_current_user() {
    if (!empty($_SESSION['fm_user'])) return (string)$_SESSION['fm_user'];
    $cfg = fm_config();
    return !empty($cfg['user']) ? (string)$cfg['user'] : 'admin';
}

/** 绑定的邮箱（未绑定时为空字符串） */
function fm_bound_email() {
    $cfg = fm_config();
    return !empty($cfg['email']) ? (string)$cfg['email'] : '';
}

/** 游客只读模式是否开启（默认开启，兼容旧配置） */
function fm_guest_allowed() {
    $cfg = fm_config();
    return !(isset($cfg['guest']) && (int)$cfg['guest'] === 0);
}

/** 邮箱格式校验，无效返回空串 */
function fm_safe_email($s) {
    $s = trim((string)$s);
    if ($s === '' || strlen($s) > 254) return '';
    return filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : '';
}

/**
 * 核心文件：管理器本体 + 配置文件
 * 默认不显示在列表中，且禁止删除/重命名
 */
function fm_core_files() {
    static $core = null;
    if ($core === null) {
        $core = array_unique(array(basename(__FILE__), 'fm_config.php', '.fm_lock.php'));
    }
    return $core;
}

function fm_is_core($name) {
    return in_array($name, fm_core_files(), true);
}

/* ---------- 文件/文件夹屏蔽列表 ---------- */

/** 配置文件中自定义的屏蔽列表（数组） */
function fm_config_hide() {
    $cfg = fm_config();
    return (!empty($cfg['hide']) && is_array($cfg['hide'])) ? $cfg['hide'] : array();
}

/** 合并后的完整屏蔽列表：内置默认 + 核心文件 + 自定义 */
function fm_hide_list() {
    static $list = null;
    if ($list === null) {
        $list = array();
        foreach (explode(',', FM_HIDE_DEFAULT) as $h) {
            $h = trim($h);
            if ($h !== '') $list[] = $h;
        }
        foreach (fm_config_hide() as $h) {
            $h = fm_safe_filename($h);
            if ($h !== '') $list[] = $h;
        }
        $list = array_values(array_unique($list));
    }
    return $list;
}

/** 名称是否命中屏蔽规则（支持 * 通配，不区分大小写） */
function fm_hide_match($name) {
    foreach (fm_hide_list() as $p) {
        if ($p === '') continue;
        if (strpos($p, '*') !== false) {
            $re = '/^' . str_replace('\*', '.*', preg_quote($p, '/')) . '$/i';
            if (preg_match($re, $name)) return true;
        } elseif (strcasecmp($p, $name) === 0) {
            return true;
        }
    }
    return false;
}

/** 相对路径是否命中屏蔽规则（含各级父目录：屏蔽 docs 时 docs/a.txt 也算命中） */
function fm_is_hidden_path($rel) {
    $rel = fm_sanitize($rel);
    if ($rel === '') return false;
    $parts = explode('/', $rel);
    $n = count($parts);
    for ($i = $n; $i >= 1; $i--) {
        if (fm_hide_match(implode('/', array_slice($parts, 0, $i)))) return true;
    }
    return false;
}

/* ---------- 路径处理 ---------- */

/**
 * 清理用户输入的相对路径：
 * 去掉 ../ 穿越片段，返回安全的相对路径（"" 表示根目录）
 */
function fm_sanitize($rel) {
    $rel = str_replace('\\', '/', (string)$rel);
    $parts = explode('/', $rel);
    $stack = array();
    foreach ($parts as $p) {
        if ($p === '' || $p === '.') continue;
        if ($p === '..') { array_pop($stack); continue; }
        $stack[] = $p;
    }
    return implode('/', $stack);
}

/** 管理器根目录：配置项 root 有效则使用，否则为管理器所在目录 */
function fm_root() {
    static $root = null;
    if ($root === null) {
        $root = __DIR__;
        $cfg = fm_config();
        if (!empty($cfg['root'])) {
            $r = rtrim(str_replace('\\', '/', (string)$cfg['root']), '/');
            if ($r !== '' && is_dir($r)) $root = $r;
        }
    }
    return $root;
}

/** 配置的根目录是否无效（用于页面提示回退） */
function fm_root_invalid() {
    $cfg = fm_config();
    if (empty($cfg['root'])) return false;
    return !is_dir($cfg['root']);
}

/** 配置文件中原始的 root 设置（未设置时为空字符串） */
function fm_config_raw_root() {
    $cfg = fm_config();
    return !empty($cfg['root']) ? (string)$cfg['root'] : '';
}

/** 相对路径 -> 绝对路径（结果必定位于根目录内；符号链接越界时返回空串） */
function fm_abs($rel) {
    $rel = fm_sanitize($rel);
    if ($rel === '') return fm_root();
    $abs = fm_root() . '/' . $rel;
    /* 防符号链接越界：已存在部分的真实路径必须在根目录内 */
    $rootReal = realpath(fm_root());
    if ($rootReal !== false) {
        $real = realpath($abs);
        if ($real === false) {   /* 目标不存在：校验最近的已存在父目录 */
            $p = dirname($abs);
            while (!is_dir($p) && dirname($p) !== $p) $p = dirname($p);
            $real = realpath($p);
        }
        if ($real !== false && $real !== $rootReal && strpos($real, $rootReal . DIRECTORY_SEPARATOR) !== 0) return '';
    }
    return $abs;
}

/** 相对路径 -> URL 用路径（逐段 rawurlencode） */
function fm_rel_link($rel) {
    $rel = fm_sanitize($rel);
    if ($rel === '') return '';
    $segs = explode('/', $rel);
    foreach ($segs as &$s) $s = rawurlencode($s);
    return implode('/', $segs);
}

/** 相对路径的父目录 */
function fm_dirname_rel($rel) {
    $d = dirname(str_replace('\\', '/', (string)$rel));
    return ($d === '.' || $d === '/' || $d === '\\') ? '' : $d;
}

/** 跳回某个目录的列表页 */
function fm_back($dir) {
    $d = fm_sanitize($dir);
    return $d === '' ? fm_self() : fm_self() . '?dir=' . urlencode($d);
}

/** 清理文件/文件夹名称（用于上传、重命名、新建） */
function fm_safe_filename($name) {
    $name = str_replace(array('\\', '/', "\0"), '', (string)$name);
    $name = preg_replace('/[\x00-\x1f\x7f]/u', '', $name);
    $name = trim($name);
    if (strlen($name) > 250) $name = substr($name, 0, 250);
    if ($name === '' || $name === '.' || $name === '..') return '';
    return $name;
}

/** 目标路径已存在时自动加 -1 -2 后缀 */
function fm_unique_path($path) {
    if (!file_exists($path)) return $path;
    $dir  = dirname($path);
    $ext  = pathinfo($path, PATHINFO_EXTENSION);
    $base = $ext !== '' ? basename($path, '.' . $ext) : basename($path);
    $i = 1;
    do {
        $cand = $dir . '/' . $base . '-' . $i . ($ext !== '' ? '.' . $ext : '');
        $i++;
    } while (file_exists($cand));
    return $cand;
}

/* ---------- 文件类型 ---------- */

function fm_ext($file) {
    return strtolower(pathinfo($file, PATHINFO_EXTENSION));
}

/** 闲置自动登出秒数（0 = 禁用；默认 30 分钟，可在设置面板自定义） */
function fm_idle_timeout() {
    $cfg = fm_config();
    return (isset($cfg['idletime']) && is_numeric($cfg['idletime'])) ? max(0, (int)$cfg['idletime']) : FM_IDLE_TIMEOUT;
}

/** 单文件在线查看/编辑上限（字节），可在账号设置中配置 */
function fm_max_text() {
    $cfg = fm_config();
    $v = !empty($cfg['maxtext']) ? (int)$cfg['maxtext'] : 0;
    return $v > 0 ? $v : FM_MAX_TEXT_SIZE;
}

/** 可在线编辑的扩展名列表，可在账号设置中配置 */
function fm_text_exts() {
    $cfg = fm_config();
    return !empty($cfg['textexts']) ? (string)$cfg['textexts'] : FM_TEXT_EXTS;
}

function fm_is_text($file) {
    $ext = fm_ext($file);
    return $ext === '' || in_array($ext, explode(',', fm_text_exts()), true);
}

function fm_is_image($file) {
    return in_array(fm_ext($file), explode(',', FM_IMAGE_EXTS), true);
}

function fm_icon_svg($label, $glyph) {
    $l = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)$label), 0, 4));
    if ($l === '') $l = 'FILE';
    $len = strlen($l);
    $fs = $len >= 4 ? 7.2 : ($len === 3 ? 8.6 : ($len === 2 ? 10 : 11.5));
    return '<svg class="fm-ico" viewBox="0 0 32 32" aria-hidden="true">'
         . '<rect x="5" y="2.5" width="22" height="27" rx="4" fill="none" stroke="currentColor" stroke-width="1.6"/>'
         . '<rect x="5.7" y="3.3" width="20.6" height="10" rx="2.6" fill="currentColor"/>'
         . '<text x="16" y="10.9" text-anchor="middle" font-size="' . $fs . '" font-weight="800" fill="var(--panel)" style="letter-spacing:0">'
         . fm_e($l) . '</text>'
         . $glyph . '</svg>';
}

function fm_icon($isDir, $name) {
    if ($isDir) {
        return '<svg class="fm-ico" viewBox="0 0 32 32" aria-hidden="true">'
             . '<path d="M3.5 9.5a2.2 2.2 0 0 1 2.2-2.2h6.6l2.6 3h11.4a2.2 2.2 0 0 1 2.2 2.2V24a2.2 2.2 0 0 1-2.2 2.2H5.7A2.2 2.2 0 0 1 3.5 24z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>'
             . '<path d="M3.8 13.2h24.4" stroke="currentColor" stroke-width="1.3" opacity=".45"/></svg>';
    }
    $ext = fm_ext($name);
    $g = array(
        'image' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><rect x="9" y="14.5" width="14" height="11" rx="1.6"/><circle cx="13" cy="18" r="1.2" fill="currentColor" stroke="none"/><path d="M9.7 24l4-3.7 3 2.8 2.3-2.2 3.3 3.1"/></g>',
        'video' => '<path d="M13 14.8v9.6l8-4.8z" fill="currentColor"/>',
        'audio' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M13.6 23v-7l6.8-1.8v7.2"/><circle cx="11.8" cy="23.2" r="1.9" fill="currentColor" stroke="none"/><circle cx="18.6" cy="21.4" r="1.9" fill="currentColor" stroke="none"/></g>',
        'archive' => '<g fill="none" stroke="currentColor" stroke-width="1.5"><rect x="9.5" y="14.5" width="13" height="11" rx="1.6"/><path d="M16 14.5v11" stroke-dasharray="2 2.2"/></g>',
        'lines' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M11 17h10M11 20h10M11 23h6.5"/></g>',
        'grid' => '<g fill="none" stroke="currentColor" stroke-width="1.4"><rect x="10" y="14.5" width="12" height="10.5" rx="1.2"/><path d="M10 18h12M10 21.3h12M14 14.5v10.5M18 14.5v10.5"/></g>',
        'chart' => '<g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M11.5 24.5v-4.5M16 24.5v-7.5M20.5 24.5v-6"/></g>',
        'code' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12.6 15.8L9 20l3.6 4.2M19.4 15.8L23 20l-3.6 4.2M17.2 15l-2.4 10"/></g>',
        'config' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M11 17h10M11 20h7M11 23h10"/><circle cx="21.5" cy="20" r="1.1" fill="currentColor" stroke="none"/></g>',
        'db' => '<g fill="none" stroke="currentColor" stroke-width="1.4"><ellipse cx="16" cy="16.8" rx="5.6" ry="2.2"/><path d="M10.4 16.8v6.4c0 1.2 2.5 2.2 5.6 2.2s5.6-1 5.6-2.2v-6.4M10.4 20c0 1.2 2.5 2.2 5.6 2.2s5.6-1 5.6-2.2"/></g>',
        'term' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 16.5l4 3.3-4 3.3M17.5 23h4.5"/></g>',
        'gear' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="16" cy="19.5" r="3.4"/><path d="M16 13.8v2.1M16 23.1v2.1M10.3 19.5h2.1M19.6 19.5h2.1M11.9 15.4l1.5 1.5M18.6 22.1l1.5 1.5M20.1 15.4l-1.5 1.5M13.4 22.1l-1.5 1.5"/></g>',
        'phone' => '<g fill="none" stroke="currentColor" stroke-width="1.5"><rect x="11.5" y="14" width="9" height="12" rx="2"/><circle cx="16" cy="23.2" r=".8" fill="currentColor" stroke="none"/></g>',
        'disc' => '<g fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="16" cy="20" r="5.5"/><circle cx="16" cy="20" r="1.5" fill="currentColor" stroke="none"/></g>',
        'font' => '<g fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11.5 24.5L16 14l4.5 10.5M13.1 21h5.8"/></g>',
        'key' => '<g fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12.8" cy="19.5" r="2.6"/><path d="M15.4 19.5h7v2.4M19.4 19.5v2.4M21.4 19.5v2"/></g>',
    );
    $label = $ext;
    $icon = 'lines';
    if (in_array($ext, explode(',', FM_IMAGE_EXTS), true) || $ext === 'svg') { $icon = 'image'; }
    elseif (in_array($ext, array('mp4','mkv','avi','mov','webm','flv','wmv','m4v','ts'), true)) { $icon = 'video'; }
    elseif (in_array($ext, array('mp3','wav','ogg','flac','m4a','aac','opus','wma'), true)) { $icon = 'audio'; }
    elseif (in_array($ext, array('zip','rar','7z','tar','gz','bz2','xz','tgz','tbz2','zst','lz4'), true)) { $icon = 'archive'; }
    elseif ($ext === 'pdf') { $icon = 'lines'; }
    elseif (in_array($ext, array('doc','docx','odt','rtf','txt','md','markdown','log'), true)) { $icon = 'lines'; }
    elseif (in_array($ext, array('xls','xlsx','ods','csv','tsv'), true)) { $icon = 'grid'; }
    elseif (in_array($ext, array('ppt','pptx','odp'), true)) { $icon = 'chart'; }
    elseif (in_array($ext, array('php','phtml','html','htm','xhtml','css','scss','sass','less','js','mjs','cjs','ts','tsx','jsx','vue','py','sh','bash','zsh','bat','cmd','ps1','c','h','cpp','hpp','cc','cs','java','go','rs','swift','kt','rb','lua','pl','r','dart','scala'), true)) { $icon = 'code'; }
    elseif (in_array($ext, array('json','xml','yml','yaml','toml','ini','conf','cfg','env','properties'), true)) { $icon = 'config'; }
    elseif (in_array($ext, array('sql','db','sqlite'), true)) { $icon = 'db'; }
    elseif (in_array($ext, array('exe','msi','com','scr','vbs','dmg','deb','rpm','appimage'), true)) { $icon = 'gear'; }
    elseif ($ext === 'apk') { $icon = 'phone'; }
    elseif (in_array($ext, array('jar','war','ear'), true)) { $icon = 'archive'; }
    elseif (in_array($ext, array('iso','img'), true)) { $icon = 'disc'; }
    elseif (in_array($ext, array('ttf','otf','woff','woff2','eot'), true)) { $icon = 'font'; }
    elseif (in_array($ext, array('pem','crt','cer','key','pub'), true)) { $icon = 'key'; }
    $labels = array('php'=>'PHP','phtml'=>'PHP','html'=>'HTML','htm'=>'HTML','xhtml'=>'HTML','css'=>'CSS','scss'=>'CSS','js'=>'JS','mjs'=>'JS','cjs'=>'JS','ts'=>'TS','jsx'=>'JSX','tsx'=>'TSX','vue'=>'VUE','py'=>'PY','sh'=>'SH','bash'=>'SH','zsh'=>'SH','bat'=>'BAT','cmd'=>'BAT','ps1'=>'PS1','jpg'=>'JPG','jpeg'=>'JPG','png'=>'PNG','webp'=>'WEBP','markdown'=>'MD');
    if (isset($labels[$ext])) $label = $labels[$ext];
    if ($label === '') $label = 'FILE';
    return fm_icon_svg($label, $g[$icon]);
}

/** 类型列显示文字：文件夹 / 扩展名大写 / 文件 */
function fm_type_label($isDir, $name) {
    if ($isDir) return '文件夹';
    $ext = fm_ext($name);
    return $ext !== '' ? strtoupper($ext) : '文件';
}

function fm_size($bytes) {
    if ($bytes < 1024) return $bytes . ' B';
    $units = array('KB', 'MB', 'GB', 'TB');
    $i = -1;
    do { $bytes /= 1024; $i++; } while ($bytes >= 1024 && $i < count($units) - 1);
    return round($bytes, 1) . ' ' . $units[$i];
}

/** 递归删除目录 */
function fm_rrmdir($dir) {
    if (!is_dir($dir)) return false;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir() && !$item->isLink()) @rmdir($item->getPathname());
        else @unlink($item->getPathname());
    }
    return @rmdir($dir);
}

/* ---------- 操作日志 ---------- */

/** 日志文件路径：旧版 .fm_log.jsonl 自动迁移；迁移失败则回退旧文件（功能优先） */
function fm_log_file() {
    static $file = null;
    if ($file === null) {
        $file = __DIR__ . '/.fm_log.php';
        $old  = __DIR__ . '/.fm_log.jsonl';
        if (!is_file($file) && is_file($old)) {
            if (@file_put_contents($file, FM_LOG_HDR . "\n" . (string)@file_get_contents($old), LOCK_EX) !== false) @unlink($old);
            else $file = $old;   /* 迁移失败（无写权限）则继续用旧文件，日志功能不断 */
        }
    }
    return $file;
}

/** 写入操作日志（超 512KB 自动保留末尾 300 行；重写时保留首行防直链桩） */
function fm_log($action, $detail = '') {
    $file = fm_log_file();
    if (is_file($file) && @filesize($file) > 131072 && function_exists('fm_log_prune')) fm_log_prune();
    if (!is_file($file)) @file_put_contents($file, FM_LOG_HDR . "\n", LOCK_EX);   /* 首次创建（含清空后）先写保护桩 */
    if (is_file($file) && filesize($file) > 524288) {
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            $keep = array();
            foreach ($lines as $l) { if (isset($l[0]) && $l[0] === '{') $keep[] = $l; }   /* 只保留 JSON 数据行 */
            $keep = array_slice($keep, -300);
            @file_put_contents($file, FM_LOG_HDR . "\n" . ($keep ? implode("\n", $keep) . "\n" : ''), LOCK_EX);
        }
    }
    $entry = array(
        't' => date('Y-m-d H:i:s'),
        /* 直接用会话判断：改密码/改用户名会中途刷新 sesskey，不能再用缓存的 fm_is_authed() */
        'user' => !empty($_SESSION['fm_auth']) ? fm_current_user() : '游客',
        'ip' => isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '',
        'action' => $action,
        'detail' => $detail,
    );
    @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

/** 读取最近操作日志（新的在前） */
function fm_log_read($limit = 200) {
    $file = fm_log_file();
    if (!is_file($file)) return array();
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return array();
    $lines = array_slice($lines, -$limit);
    $out = array();
    foreach ($lines as $l) {
        $d = json_decode($l, true);
        if (is_array($d)) $out[] = $d;
    }
    return array_reverse($out);
}

/* ---------- 复制 / ZIP ---------- */

/** 递归复制文件或文件夹 */
function fm_copy_path($src, $dst) {
    if (is_dir($src)) {
        if (!@mkdir($dst, 0755, true) && !is_dir($dst)) return false;
        $items = @scandir($src);
        if (!is_array($items)) return false;
        foreach ($items as $it) {
            if ($it === '.' || $it === '..') continue;
            if (!fm_copy_path($src . '/' . $it, $dst . '/' . $it)) return false;
        }
        return true;
    }
    return @copy($src, $dst);
}

/** 递归添加到 ZIP（$zpath 为 ZIP 内部路径；$encrypt 非空时尝试 AES-256 加密） */
function fm_zip_add($zip, $abs, $zpath, &$count, $encrypt = '', &$encFail = false) {
    if (is_dir($abs)) {
        if ($zpath !== '') { $zip->addEmptyDir($zpath); $count++; }
        $items = @scandir($abs);
        if (!is_array($items)) return;
        foreach ($items as $it) {
            if ($it === '.' || $it === '..') continue;
            if (FM_HIDE_CORE && fm_is_core($it) && dirname($abs) === __DIR__) continue;   // 不打包核心文件
            fm_zip_add($zip, $abs . '/' . $it, $zpath === '' ? $it : $zpath . '/' . $it, $count, $encrypt, $encFail);
        }
    } else {
        if ($zip->addFile($abs, $zpath)) {
            $count++;
            if ($encrypt !== '') {
                if (defined('ZipArchive::EM_AES_256') && @$zip->setEncryptionName($zpath, ZipArchive::EM_AES_256, $encrypt)) { /* 加密成功 */ }
                else $encFail = true;
            }
        }
    }
}

/** 创建 ZIP：$items 为相对根目录的路径数组；返回 [成功, 结果] */
function fm_zip_create($items, $destDir, $zipName, $encrypt = '') {
    if (!class_exists('ZipArchive')) return array(false, 'The PHP environment lacks the ZipArchive extension, cannot package/extract');
    $tmp = tempnam(sys_get_temp_dir(), 'fmz');
    if ($tmp === false) return array(false, 'Unable to create temporary file');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return array(false, 'Failed to create ZIP file'); }
    $count = 0; $encFail = false;
    foreach ($items as $rel) {
        $abs = fm_abs($rel);
        if (!file_exists($abs)) continue;
        fm_zip_add($zip, $abs, basename($abs), $count, $encrypt, $encFail);
    }
    $zip->close();
    if ($count === 0) { @unlink($tmp); return array(false, 'No content can be added to the archive (file read failed)'); }
    $final = fm_unique_path($destDir . '/' . $zipName);
    if (!@rename($tmp, $final)) {
        if (!@copy($tmp, $final)) { @unlink($tmp); return array(false, 'Failed to save archive, please check directory write permission'); }
        @unlink($tmp);
    }
    return array(true, array('path' => $final, 'count' => $count, 'encFail' => $encFail));
}





/** Verify 6-digit dynamic code (±30s tolerance), time-safe comparison */

/* ---------- 访问限制配置读取 ---------- */

/** 上传黑名单（逗号分隔扩展名，空 = 不限制） */
function fm_up_blacklist() {
    $cfg = fm_config();
    return !empty($cfg['upblack']) && is_string($cfg['upblack']) ? trim($cfg['upblack']) : '';
}

function fm_up_blacklisted($name) {
    $bl = fm_up_blacklist();
    if ($bl === '') return false;
    $ext = fm_ext($name);
    return $ext !== '' && in_array($ext, explode(',', $bl), true);
}


/* ---------- 文件夹加密（游客需密码，管理员直通） ---------- */

/** 加密文件夹表：相对路径 => 密码哈希（只存哈希，不存明文） */
function fm_enc_list() {
    $cfg = fm_config();
    return (!empty($cfg['enc']) && is_array($cfg['enc'])) ? $cfg['enc'] : array();
}

/** 该路径本身是否为加密文件夹 */
function fm_enc_is_locked_dir($rel) {
    $list = fm_enc_list();
    return isset($list[fm_sanitize($rel)]);
}

/** 当前会话是否已解锁某加密文件夹（退出/超时会话销毁后失效） */
function fm_enc_unlocked($rel) {
    return !empty($_SESSION['fm_enc']) && is_array($_SESSION['fm_enc']) && !empty($_SESSION['fm_enc'][$rel]);
}

function fm_enc_unlock($rel) {
    if (empty($_SESSION['fm_enc']) || !is_array($_SESSION['fm_enc'])) $_SESSION['fm_enc'] = array();
    $_SESSION['fm_enc'][$rel] = time();
}

/** 文件夹候选（供加密面板与复制目录树）：递归扫根目录（深度≤6，上限 500 项，跳过屏蔽/核心/软链） */
function fm_enc_dir_options() {
    $out = array();
    $root = fm_root();
    $scan = function ($d, $rel, $depth) use (&$scan, &$out, $root) {
        if (count($out) >= 500 || $depth > 6) return;
        $list = @scandir($d);
        if (!is_array($list)) return;
        foreach ($list as $n) {
            if ($n === '.' || $n === '..') continue;
            $p = $d . '/' . $n;
            if (!is_dir($p) || is_link($p)) continue;
            if (fm_is_core($n) || fm_hide_match($n)) continue;
            $r = $rel === '' ? $n : $rel . '/' . $n;
            $out[] = $r;
            $scan($p, $r, $depth + 1);
            if (count($out) >= 500) return;
        }
    };
    $scan($root, '', 0);
    sort($out, SORT_STRING);
    return $out;
}

/** 写入拦截：上传黑名单 + 服务器配置类点文件（扣截写路径，与显示屏蔽无关） */
function fm_write_blocked($name) {
    $base = strtolower(basename(str_replace('\\', '/', (string)$name)));
    foreach (explode(',', FM_WRITE_BLOCK_DEFAULT) as $d) {
        if ($d !== '' && $base === strtolower(trim($d))) return true;
    }
    return fm_up_blacklisted($name);
}

/** 校验某加密文件夹的访问密码 */
function fm_enc_verify($rel, $pwd) {
    $list = fm_enc_list();
    $rel  = fm_sanitize($rel);
    return isset($list[$rel]) && is_string($list[$rel]) && password_verify((string)$pwd, $list[$rel]);
}

/** 同步清除某文件夹的加密记录（删除文件夹时调用；目录已不存在才会走到这） */
function fm_enc_clear($rel) {
    $rel = fm_sanitize($rel);
    $cfg = fm_config();
    if ($cfg === null || empty($cfg['enc']) || !is_array($cfg['enc']) || !isset($cfg['enc'][$rel])) return;
    unset($cfg['enc'][$rel]);
    if (!count($cfg['enc'])) unset($cfg['enc']);
    fm_save_config($cfg);
}

/**
 * 路径上首个"加密且本会话未解锁"的文件夹（逐级检查，支持嵌套）
 * 返回空串 = 可访问；管理员登录后永远可访问
 */
function fm_enc_gate($rel) {
    if (fm_is_authed()) return '';                 // 管理员直通，不需密码
    $list = fm_enc_list();
    if (!$list) return '';
    $rel = fm_sanitize($rel);
    if ($rel === '') return '';
    $parts = explode('/', $rel);
    $acc = '';
    foreach ($parts as $p) {
        $acc = $acc === '' ? $p : $acc . '/' . $p;
        if (isset($list[$acc]) && !fm_enc_unlocked($acc)) return $acc;   // 从外到内，先要求最外层
    }
    return '';
}

/** 被加密拦住时：跳到解锁页 */
function fm_enc_require($rel) {
    $lock = fm_enc_gate($rel);
    if ($lock === '') return;
    fm_redirect(fm_self() . '?unlock=' . urlencode($lock) . '&to=' . urlencode(fm_sanitize($rel)));
}

/** 列表/搜索中是否该隐藏该项（加密文件夹本身仍显示，其内部内容不显示） */
function fm_enc_hide_in_search($rel) {
    return fm_enc_gate(fm_dirname_rel(fm_sanitize($rel))) !== '';
}

/** 列表缩略图条件：图片且不超过大小上限 */
function fm_thumb_ok($isDir, $name, $size) {
    return !$isDir && fm_is_image($name) && $size > 0 && $size <= FM_THUMB_MAX;
}

/* ---------- 内置语法高亮（服务端渲染，零外部依赖） ---------- */

function fm_hl_escape($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** 代码高亮类别：clike/php/python/hash/markup/css/sql/plain */
function fm_hl_cat($ext) {
    $ext = strtolower((string)$ext);
    if ($ext === 'php' || $ext === 'phtml') return 'php';
    if (in_array($ext, array('html','htm','xml','svg','xsl','vue'), true)) return 'markup';
    if (in_array($ext, array('css','scss','less'), true)) return 'css';
    if ($ext === 'sql') return 'sql';
    if ($ext === 'py') return 'python';
    if (in_array($ext, array('sh','bash','yml','yaml','ini','conf','cfg','env','toml'), true)) return 'hash';
    if (in_array($ext, array('md','markdown','diff','patch','txt','log'), true)) return 'plain';
    return 'clike';
}

function fm_hl_kw($cat) {
    if ($cat === 'php') return 'abstract|and|array|as|break|callable|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|empty|endforeach|endif|enum|extends|final|finally|fn|for|foreach|function|global|goto|if|implements|include|include_once|instanceof|insteadof|interface|isset|list|match|namespace|new|or|print|private|protected|public|readonly|require|require_once|return|static|switch|throw|trait|try|unset|use|var|while|xor|yield|true|false|null';
    if ($cat === 'python') return 'and|as|assert|async|await|break|class|continue|def|del|elif|else|except|finally|for|from|global|if|import|in|is|lambda|nonlocal|not|or|pass|raise|return|try|while|with|yield|self|True|False|None';
    if ($cat === 'hash') return 'true|false|export|source|set|if|then|fi|for|do|done|elif|else|function|return|import|server|location';
    if ($cat === 'sql') return 'SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CREATE|TABLE|DROP|ALTER|JOIN|LEFT|RIGHT|INNER|OUTER|ON|GROUP|BY|ORDER|LIMIT|OFFSET|AS|AND|OR|NOT|NULL|PRIMARY|KEY|INDEX|DISTINCT|UNION|HAVING|COUNT|SUM|AVG|MIN|MAX|VIEW|EXISTS';
    return 'abstract|as|async|await|break|case|catch|class|const|continue|debugger|default|delete|do|else|enum|export|extends|false|final|finally|for|function|get|goto|if|implements|import|in|instanceof|interface|let|new|null|package|private|protected|public|readonly|return|static|super|switch|this|throw|true|try|typeof|var|void|while|with|yield';
}

/** 通用词法高亮：注释/字符串/变量/数字/关键字/PHP 标记 */
function fm_hl_generic($code, $cat) {
    $code = str_replace(array("\r\n", "\r"), "\n", $code);
    $kw   = fm_hl_kw($cat);
    $hash = ($cat === 'php' || $cat === 'hash');
    $var  = ($cat === 'php');
    $ptag = ($cat === 'php');
    $re = '/(?P<cmt>\\/\\*[\\s\\S]*?(?:\\*\\/|$)|\\/\\/[^\\n]*' . ($hash ? '|#[^\\n]*' : '') . ')'
        . '|(?P<str>"(?:\\\\.|[^"\\\\\\n])*"?|\'(?:\\\\.|[^\'\\\\\\n])*\'?)'
        . ($var ? '|(?P<var>\\$[a-zA-Z_\\x7f-\\xff][\\w\\x7f-\\xff]*)' : '')
        . '|(?P<num>\\b\\d+(?:\\.\\d+)?\\b|\\b0[xX][0-9a-fA-F]+\\b)'
        . '|(?P<kw>\\b(?:' . $kw . ')\\b)'
        . ($ptag ? '|(?P<ptag><\\?(?:php|=)?|\\?>)' : '')
        . '/i';
    if (!preg_match_all($re, $code, $ms, PREG_OFFSET_CAPTURE)) return fm_hl_escape($code);
    $out = ''; $pos = 0; $n = count($ms[0]);
    for ($i = 0; $i < $n; $i++) {
        $start = $ms[0][$i][1]; $text = $ms[0][$i][0];
        if ($start > $pos) $out .= fm_hl_escape(substr($code, $pos, $start - $pos));
        $cls = '';
        foreach (array('cmt','str','var','num','kw','ptag') as $g) {
            if (isset($ms[$g][$i]) && $ms[$g][$i][1] === $start) { $cls = $g; break; }
        }
        if ($cls === 'cmt')       $out .= '<span class="hc">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'str')   $out .= '<span class="hs">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'var')   $out .= '<span class="hv">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'num')   $out .= '<span class="hn">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'kw')    $out .= '<span class="hk">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'ptag')  $out .= '<span class="hp">' . fm_hl_escape($text) . '</span>';
        else                      $out .= fm_hl_escape($text);
        $pos = $start + strlen($text);
    }
    if ($pos < strlen($code)) $out .= fm_hl_escape(substr($code, $pos));
    return $out;
}

/** 标记语言（html/xml/svg）：标签着色 */
function fm_hl_markup($code) {
    $code = str_replace(array("\r\n", "\r"), "\n", $code);
    /* 先提取 <style> 内容做 CSS 高亮（占位保护） */
    $styles = array();
    $code = preg_replace_callback('/(<style[^>]*>)([\s\S]*?)(<\/style>)/i', function ($m) use (&$styles) {
        $styles[] = '<span class="hp">&lt;</span><span class="ht">style</span><span class="hp">&gt;</span>'
                  . fm_hl_css($m[2])
                  . '<span class="hp">&lt;/</span><span class="ht">style</span><span class="hp">&gt;</span>';
        return "\x03ST" . (count($styles) - 1) . "\x03";
    }, $code);
    $re = '/(?P<cmt><!--[\\s\\S]*?-->)|(?P<tag><\\/?[a-zA-Z!][^>]*>?)/';
    if (!preg_match_all($re, $code, $ms, PREG_OFFSET_CAPTURE)) {
        $out = preg_replace_callback('/\\x03ST(\\d+)\\x03/', function ($m) use ($styles) { return isset($styles[(int)$m[1]]) ? $styles[(int)$m[1]] : ''; }, $code);
        return $out;
    }
    $out = ''; $pos = 0; $n = count($ms[0]);
    for ($i = 0; $i < $n; $i++) {
        $start = $ms[0][$i][1]; $text = $ms[0][$i][0];
        if ($start > $pos) $out .= fm_hl_escape(substr($code, $pos, $start - $pos));
        if (isset($ms['cmt'][$i]) && $ms['cmt'][$i][1] === $start) {
            $out .= '<span class="hc">' . fm_hl_escape($text) . '</span>';
        } else {
            $t = fm_hl_escape($text);
            $t = preg_replace('/^(&lt;\\/?)([a-zA-Z!][^&]*)/', '\1<span class="hk">\\2</span>', $t, 1);
            $out .= '<span class="ht">' . $t . '</span>';
        }
        $pos = $start + strlen($text);
    }
    if ($pos < strlen($code)) $out .= fm_hl_escape(substr($code, $pos));
    /* 回填 style 块 */
    $out = preg_replace_callback('/\\x03ST(\\d+)\\x03/', function ($m) use ($styles) {
        return isset($styles[(int)$m[1]]) ? $styles[(int)$m[1]] : '';
    }, $out);
    return $out;
}

/** CSS 高亮：注释/@规则/选择器/属性/数值/颜色 */
function fm_hl_css($code) {
    $code = str_replace(array("\r\n", "\r"), "\n", $code);
    $re = '/(?P<cmt>\\/\\*[\\s\\S]*?\\*/)|(?P<at>@[a-zA-Z-]+)|(?P<sel>[^{}\\n]+)(?=\\s*\\{)|(?P<prop>[-a-zA-Z]+)(?=\\s*:)|(?P<num>#[0-9a-fA-F]{3,8}\\b|\\b\\d+(?:\\.\\d+)?(?:px|em|rem|%|vh|vw|s|ms)?\\b)|(?P<str>"[^"\\n]*"|\'[^\'\\n]*\')/';
    if (!preg_match_all($re, $code, $ms, PREG_OFFSET_CAPTURE)) return fm_hl_escape($code);
    $out = ''; $pos = 0; $n = count($ms[0]);
    for ($i = 0; $i < $n; $i++) {
        $start = $ms[0][$i][1]; $text = $ms[0][$i][0];
        if ($start > $pos) $out .= fm_hl_escape(substr($code, $pos, $start - $pos));
        $cls = '';
        foreach (array('cmt','at','sel','prop','num','str') as $g) {
            if (isset($ms[$g][$i]) && $ms[$g][$i][1] === $start) { $cls = $g; break; }
        }
        if ($cls === 'cmt')  $out .= '<span class="hc">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'at')  $out .= '<span class="hk">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'sel') $out .= '<span class="ht">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'prop')$out .= '<span class="hv">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'num') $out .= '<span class="hn">' . fm_hl_escape($text) . '</span>';
        elseif ($cls === 'str') $out .= '<span class="hs">' . fm_hl_escape($text) . '</span>';
        else                    $out .= fm_hl_escape($text);
        $pos = $start + strlen($text);
    }
    if ($pos < strlen($code)) $out .= fm_hl_escape(substr($code, $pos));
    return $out;
}

/** 入口：按类别分发 */
function fm_highlight($code, $cat) {
    if ($cat === 'markup') return fm_hl_markup($code);
    if ($cat === 'css')    return fm_hl_css($code);
    if ($cat === 'plain')  return fm_hl_escape($code);
    return fm_hl_generic($code, $cat);
}

/* ---------- 简易 Markdown 渲染 ---------- */

/** 过滤 URL，阻止 javascript:/data: 等危险协议 */
function fm_md_url($u) {
    $u = trim($u);
    if ($u === '') return '';
    if (preg_match('/^(javascript|data|vbscript)\s*:/i', $u)) return '';
    return $u;
}

/** 行内元素渲染（输入已 HTML 转义） */
function fm_md_inline($s) {
    $stack = array();
    $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$stack) {
        $stack[] = '<code>' . $m[1] . '</code>';
        return "\x01" . (count($stack) - 1) . "\x01";
    }, $s);
    $s = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;.*?&quot;)?\)/', function ($m) {
        $u = fm_md_url($m[2]);
        return $u === '' ? $m[1] : '<img src="' . $u . '" alt="' . $m[1] . '" loading="lazy">';
    }, $s);
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;.*?&quot;)?\)/', function ($m) {
        $u = fm_md_url($m[2]);
        return $u === '' ? $m[1] : '<a href="' . $u . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
    }, $s);
    $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('/(^|[^*\w])\*([^*\n]+)\*(?!\w)/', '$1<em>$2</em>', $s);
    $s = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $s);
    $s = preg_replace_callback('/\x01(\d+)\x01/', function ($m) use ($stack) {
        return isset($stack[(int)$m[1]]) ? $stack[(int)$m[1]] : '';
    }, $s);
    return $s;
}

/** Markdown 正文渲染：先整体转义 HTML 再解析，天然防 XSS */
function fm_markdown($text) {
    $text = str_replace(array("\r\n", "\r"), "\n", (string)$text);
    $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    if (trim($text) === '') return '';

    /* 保护围栏代码块 ```（带语言标记时用内置高亮着色） */
    $blocks = array();
    $text = preg_replace_callback('/```[^\n]*\n(?:.*?\n)?```|```.*/s', function ($m) use (&$blocks) {
        $lang = '';
        if (preg_match('/^```([a-zA-Z0-9_+-]*)/', $m[0], $lm)) $lang = strtolower($lm[1]);
        $body = preg_replace('/^```[^\n]*\n?/', '', $m[0]);
        $body = preg_replace('/\n?```$/', '', $body);
        $body = rtrim($body, "\n");
        $blocks[] = '<pre><code>' . ($lang !== '' ? fm_highlight($body, fm_hl_cat($lang)) : fm_hl_escape($body)) . '</code></pre>';
        return "\x03B" . (count($blocks) - 1) . "\x03";
    }, $text);

    $lines = explode("\n", $text);
    $out = '';
    $para = array(); $quote = array(); $listStack = array();   /* 嵌套列表栈：[type, indent] */

    $flushPara = function () use (&$para, &$out) {
        if (count($para)) { $out .= '<p>' . implode('<br>', $para) . '</p>'; $para = array(); }
    };
    $closeList = function () use (&$listStack, &$out) {
        while (count($listStack)) { $top = array_pop($listStack); $out .= '</' . $top[0] . '>'; }
    };
    $flushQuote = function () use (&$quote, &$out) {
        if (count($quote)) { $out .= '<blockquote>' . implode('<br>', $quote) . '</blockquote>'; $quote = array(); }
    };
    $flushAll = function () use ($flushPara, $closeList, $flushQuote) { $flushPara(); $closeList(); $flushQuote(); };

    for ($i = 0, $n = count($lines); $i < $n; $i++) {
        $line = $lines[$i];

        /* 代码块占位 */
        if (preg_match('/^\s*\x03B(\d+)\x03\s*$/', $line, $m)) { $flushAll(); $out .= $blocks[(int)$m[1]]; continue; }
        /* 空行 */
        if (trim($line) === '') { $flushAll(); continue; }
        /* 标题 # ~ ###### */
        if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $m)) {
            $flushAll();
            $lv = strlen($m[1]);
            $out .= '<h' . $lv . '>' . fm_md_inline(trim($m[2])) . '</h' . $lv . '>';
            continue;
        }
        /* 水平线 --- *** ___ */
        if (preg_match('/^\s*(-{3,}|\*{3,}|_{3,})\s*$/', $line)) { $flushAll(); $out .= '<hr>'; continue; }
        /* 表格：本行含 | 且下一行是分隔行 */
        if (strpos($line, '|') !== false && isset($lines[$i + 1]) && strpos($lines[$i + 1], '|') !== false
            && preg_match('/^\s*\|?\s*:?-{2,}[\s:|-]*$/', $lines[$i + 1])) {
            $flushAll();
            $html = '<table><thead><tr>';
            foreach (array_map('trim', explode('|', trim($line, " \t|"))) as $c) $html .= '<th>' . fm_md_inline($c) . '</th>';
            $html .= '</tr></thead><tbody>';
            $i += 2;
            for (; $i < $n; $i++) {
                if (trim($lines[$i]) === '' || strpos($lines[$i], '|') === false) { $i--; break; }
                $html .= '<tr>';
                foreach (array_map('trim', explode('|', trim($lines[$i], " \t|"))) as $c) $html .= '<td>' . fm_md_inline($c) . '</td>';
                $html .= '</tr>';
            }
            $out .= $html . '</tbody></table>';
            continue;
        }
        /* 引用 > */
        if (preg_match('/^\s*&gt;\s?(.*)$/', $line, $m)) {
            $flushPara(); $closeList();
            $quote[] = fm_md_inline($m[1]);
            continue;
        }
        /* 列表：无序/有序/任务，支持缩进嵌套 */
        $isUl = preg_match('/^(\s*)[-*+]\s+(.*)$/', $line, $lm);
        $isOl = !$isUl && preg_match('/^(\s*)\d+[.)、]\s+(.*)$/', $line, $om);
        if ($isUl || $isOl) {
            $m = $isUl ? $lm : $om;
            $indent = strlen(str_replace("\t", '    ', $m[1]));
            $type = $isUl ? 'ul' : 'ol';
            $content = $m[2];
            $flushPara(); $flushQuote();
            while (true) {
                $d = count($listStack);
                if ($d === 0) { $out .= '<' . $type . '>'; $listStack[] = array($type, $indent); break; }
                $top = $listStack[$d - 1];
                if ($indent >= $top[1] + 2) { $out .= '<' . $type . '>'; $listStack[] = array($type, $indent); break; }   /* 更深一层 */
                if ($indent >= $top[1] - 1) {   /* 同级（容差 1 格） */
                    if ($top[0] !== $type) { array_pop($listStack); $out .= '</' . $top[0] . '>'; $out .= '<' . $type . '>'; $listStack[] = array($type, $indent); }
                    break;
                }
                array_pop($listStack); $out .= '</' . $top[0] . '>';   /* 更浅：退一层重比 */
            }
            if (preg_match('/^\\[( |x|X)\\]\\s*(.*)$/', $content, $tm)) {
                $out .= '<li class="md-task"><input type="checkbox" disabled' . (strtolower($tm[1]) === 'x' ? ' checked' : '') . '> ' . fm_md_inline($tm[2]) . '</li>';
            } else {
                $out .= '<li>' . fm_md_inline($content) . '</li>';
            }
            continue;
        }
        $closeList(); $flushQuote();
        $para[] = fm_md_inline($line);
    }
    $flushAll();
    return $out;
}

/* ============================================================
 *  写操作处理（均需已登录 + CSRF）
 * ========================================================== */

/** AJAX JSON 响应 */
function fm_json_response($ok, $msg) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => (bool)$ok, 'msg' => $msg), JSON_UNESCAPED_UNICODE);
    exit;
}

/** AJAX：检查目标目录中已存在的同名文件 */
function fm_handle_checkname() {
    $dir  = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $dest = fm_abs($dir);
    if (!is_dir($dest)) fm_json_response(false, '目标目录不存在');
    $exists = array();
    $arr = json_decode(isset($_POST['names']) ? (string)$_POST['names'] : '[]', true);
    if (is_array($arr)) {
        foreach ($arr as $nm) {
            /* 与上传同款分段清理：路径中的 / 不能被 fm_safe_filename 剥掉 */
            $nm = fm_sanitize(str_replace('\\', '/', (string)$nm));
            $segs = explode('/', $nm);
            $clean = array();
            foreach ($segs as $sg) {
                $sg = fm_safe_filename($sg);
                if ($sg !== '') $clean[] = $sg;
            }
            if (!count($clean)) continue;
            $nm = implode('/', $clean);
            if (file_exists($dest . '/' . $nm)) $exists[] = $nm;
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => true, 'exists' => $exists), JSON_UNESCAPED_UNICODE);
    exit;
}

function fm_handle_upload() {
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $dir  = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $dest = fm_abs($dir);
    if (!is_dir($dest)) {
        if ($isAjax) fm_json_response(false, '目标目录不存在');
        fm_flash('目标目录不存在', 'err'); fm_redirect(fm_back($dir));
    }

    $names = isset($_FILES['files']['name']) ? (array)$_FILES['files']['name'] : array();
    $paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $ows   = (isset($_POST['overwrite']) && is_array($_POST['overwrite'])) ? $_POST['overwrite'] : array();
    $ok = 0; $fail = 0; $owCnt = 0; $rnCnt = 0; $dirCnt = 0; $blCnt = 0; $blNames = array();
    for ($i = 0, $n = count($names); $i < $n; $i++) {
        $err = isset($_FILES['files']['error'][$i]) ? $_FILES['files']['error'][$i] : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK) { $fail++; continue; }
        $tmp = $_FILES['files']['tmp_name'][$i];
        if (!is_uploaded_file($tmp)) { $fail++; continue; }
        /* 相对路径（文件夹上传）：逐段清理后拼回，确保不出根目录 */
        $rel   = isset($paths[$i]) ? (string)$paths[$i] : (string)$names[$i];
        $rel   = fm_sanitize(str_replace('\\', '/', $rel));
        $segs  = explode('/', $rel);
        $clean = array();
        foreach ($segs as $sg) {
            $sg = fm_safe_filename($sg);
            if ($sg !== '') $clean[] = $sg;
        }
        if (!count($clean)) { $fail++; continue; }
        $name = $clean[count($clean) - 1];
        if (FM_HIDE_CORE && fm_is_core($name)) { $fail++; continue; }   // 禁止覆盖核心文件
        if (fm_write_blocked($name)) { $fail++; $blCnt++; $blNames[] = $rel; continue; }   // 上传黑名单/点文件拦截（日志在循环后汇总写入）

        /* 按相对路径自动创建子目录 */
        $dirPart = count($clean) > 1 ? implode('/', array_slice($clean, 0, count($clean) - 1)) : '';
        $fullDir = $dest . ($dirPart !== '' ? '/' . $dirPart : '');
        if ($dirPart !== '' && !is_dir($fullDir)) {
            if (!@mkdir($fullDir, 0755, true)) { $fail++; continue; }
            $dirCnt++;
        }
        $target = $fullDir . '/' . $name;
        if (file_exists($target)) {
            if (isset($ows[$i]) && (string)$ows[$i] === '1') {
                $owCnt++;                        // 用户选择：覆盖原文件
            } else {
                $target = fm_unique_path($target);
                $rnCnt++;                        // 自动重命名 name-1.ext
            }
        }
        if (@move_uploaded_file($tmp, $target)) { $ok++; fm_log('上传', $rel !== '' ? $rel : $name); } else $fail++;
    }
    if ($blCnt) fm_log('上传被拦截', '命中上传黑名单：' . implode('、', array_slice($blNames, 0, 5)) . ($blCnt > 5 ? ' 等 ' . $blCnt . ' 个' : ''));
    if ($ok + $fail === 0) {
        $msg = '未选择任何文件'; $type = 'warn';
    } else {
        $extra = array();
        if ($blCnt)  $extra[] = "黑名单拦截 {$blCnt} 个";
        if ($owCnt)  $extra[] = "覆盖 {$owCnt} 个";
        if ($rnCnt)  $extra[] = "重命名 {$rnCnt} 个";
        if ($dirCnt) $extra[] = "新建目录 {$dirCnt} 个";
        $msg = "上传完成：成功 {$ok} 个" . ($extra ? '（' . implode('，', $extra) . '）' : '') . ($fail ? "，失败 {$fail} 个" : '');
        $type = $fail ? 'warn' : 'ok';
    }
    if ($isAjax) fm_json_response($fail === 0 && $ok > 0, $msg);
    fm_flash($msg, $type);
    fm_redirect(fm_back($dir));
}

/**
 * 分片上传（AJAX）：降低单次请求体积，弱网下自动重试，避免一次性大 POST 被中断。
 * 每个分片请求携带 upload_id/path/index/total/overwrite，分片暂存于 /tmp/fm_up_<id>/；
 * 收到最后一个分片后校验分片完整性并合并写入目标目录（同样经过核心文件/黑名单校验）。
 */
function fm_handle_upload_chunk() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $dest = fm_abs($dir);
    if (!is_dir($dest)) fm_json_response(false, '目标目录不存在');

    $uid = isset($_POST['upload_id']) ? (string)$_POST['upload_id'] : '';
    if (!preg_match('/^[a-f0-9]{32}$/', $uid)) fm_json_response(false, '无效的上传会话');
    $index = isset($_POST['index']) ? (int)$_POST['index'] : -1;
    $total = isset($_POST['total']) ? (int)$_POST['total'] : 0;
    if ($index < 0 || $total < 1 || $index >= $total || $total > 50000) fm_json_response(false, '无效的分片参数');

    $rel = isset($_POST['path']) ? (string)$_POST['path'] : '';
    $rel = fm_sanitize(str_replace('\\', '/', $rel));
    $segs = explode('/', $rel);
    $clean = array();
    foreach ($segs as $sg) {
        $sg = fm_safe_filename($sg);
        if ($sg !== '') $clean[] = $sg;
    }
    if (!count($clean)) fm_json_response(false, '文件名无效');
    $rel = implode('/', $clean);
    $name = $clean[count($clean) - 1];
    if (FM_HIDE_CORE && fm_is_core($name)) fm_json_response(false, '该文件受保护，禁止上传');
    if (fm_write_blocked($name)) fm_json_response(false, '该文件类型在上传黑名单中，禁止上传');

    /* 分片文件校验 */
    $hasChunk = isset($_FILES['chunk']) && is_array($_FILES['chunk']) && isset($_FILES['chunk']['error']) && $_FILES['chunk']['error'] === UPLOAD_ERR_OK;
    if (!$hasChunk && !($total === 1 && isset($_FILES['chunk']['error']) && $_FILES['chunk']['error'] === UPLOAD_ERR_NO_FILE)) {
        fm_json_response(false, '分片上传失败');
    }
    $tmp = $hasChunk ? $_FILES['chunk']['tmp_name'] : '';
    if ($hasChunk) {
        if (!is_uploaded_file($tmp)) fm_json_response(false, '分片上传无效');
        $csize = @filesize($tmp);
        if ($csize === false || $csize > 8 * 1024 * 1024) fm_json_response(false, '分片过大');
    }

    /* 临时目录（仅清理超过 1 小时的遗留目录） */
    $tmpRoot = function_exists('sys_get_temp_dir') ? sys_get_temp_dir() : '/tmp';
    @set_time_limit(120);
    foreach ((array)@glob($tmpRoot . '/fm_up_*', GLOB_ONLYDIR) as $oldDir) {
        if (is_dir($oldDir) && !is_link($oldDir) && @filemtime($oldDir) < time() - 3600) fm_rrmdir($oldDir);
    }
    $tdir = $tmpRoot . '/fm_up_' . $uid;
    if (is_link($tdir)) fm_json_response(false, '临时目录无效');
    if (!is_dir($tdir) && !@mkdir($tdir, 0700, true)) fm_json_response(false, '无法创建临时目录');

    $part = $tdir . '/' . $index . '.part';
    if ($hasChunk) {
        if (!@move_uploaded_file($tmp, $part)) fm_json_response(false, '保存分片失败');
    } else {
        if (@file_put_contents($part, '') === false) fm_json_response(false, '保存分片失败');
    }
    @file_put_contents($tdir . '/meta.json', json_encode(array(
        'dir' => fm_sanitize($dir), 'path' => $rel,
        'overwrite' => (!empty($_POST['overwrite']) && (string)$_POST['overwrite'] === '1') ? 1 : 0,
    )), LOCK_EX);

    if ($index !== $total - 1) fm_json_response(true, '分片已接收');

    /* 最后一个分片到达：检查完整性、合并并落盘 */
    $sum = 0;
    for ($i = 0; $i < $total; $i++) {
        $p = $tdir . '/' . $i . '.part';
        if (!is_file($p)) fm_json_response(false, '分片不完整，请重试');
        $sum += (int)@filesize($p);
        if ($sum > 512 * 1024 * 1024) { fm_rrmdir($tdir); fm_json_response(false, '文件超过 512MB 限制'); }
    }

    $dirPart = count($clean) > 1 ? implode('/', array_slice($clean, 0, count($clean) - 1)) : '';
    $fullDir = $dest . ($dirPart !== '' ? '/' . $dirPart : '');
    $dirCreated = false;
    if ($dirPart !== '' && !is_dir($fullDir)) {
        if (!@mkdir($fullDir, 0755, true)) { fm_rrmdir($tdir); fm_json_response(false, '创建目录失败'); }
        $dirCreated = true;
    }
    $target = $fullDir . '/' . $name;
    $overwrite = !empty($_POST['overwrite']) && (string)$_POST['overwrite'] === '1';
    if (file_exists($target) && !$overwrite) $target = fm_unique_path($target);

    $out = @fopen($target, 'wb');
    if (!$out) { fm_rrmdir($tdir); fm_json_response(false, '写入目标文件失败'); }
    $writeOk = true;
    for ($i = 0; $i < $total; $i++) {
        $in = @fopen($tdir . '/' . $i . '.part', 'rb');
        if (!$in || @stream_copy_to_stream($in, $out) === false) $writeOk = false;
        if ($in) @fclose($in);
        if (!$writeOk) break;
    }
    @fclose($out);
    fm_rrmdir($tdir);
    if (!$writeOk) { @unlink($target); fm_json_response(false, '合并分片失败'); }

    fm_log('上传', $rel . ($dirCreated ? '（新建目录）' : ''));
    fm_json_response(true, '上传成功');
}

function fm_handle_mkdir() {
    $dir  = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $name = fm_safe_filename(isset($_POST['name']) ? (string)$_POST['name'] : '');
    if ($name === '') { fm_flash('文件夹名称不能为空', 'err'); fm_redirect(fm_back($dir)); }
    if (FM_HIDE_CORE && fm_is_core($name)) { fm_flash('该名称为系统保留，请换一个', 'err'); fm_redirect(fm_back($dir)); }
    $target = fm_abs($dir === '' ? $name : $dir . '/' . $name);
    if (file_exists($target)) {
        fm_flash('同名文件或文件夹已存在', 'err');
    } elseif (!@mkdir($target, 0755, true)) {
        fm_flash('创建失败，请检查目录写权限', 'err');
    } else {
        fm_log('新建文件夹', $name); fm_flash('文件夹 "' . $name . '" 创建成功');
    }
    fm_redirect(fm_back($dir));
}

function fm_handle_delete() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    if ($rel === '') { fm_flash('无效的路径', 'err'); fm_redirect(fm_back($dir)); }
    $abs  = fm_abs($rel);
    $name = basename($abs);
    if (fm_is_core($name)) {
        fm_flash('系统文件受保护，禁止删除', 'err');
        fm_redirect(fm_back($dir));
    }
    if (!file_exists($abs)) {
        fm_flash('目标不存在或已被删除', 'err');
    } else {
        $isDirDel = is_dir($abs);
        $r = fm_trash_put($rel);
        if ($r[0]) {
            fm_log($isDirDel ? '删除文件夹' : '删除文件', $rel . '（移入回收站）');
            fm_flash(($isDirDel ? '文件夹' : '文件') . ' "' . $name . '" 已移入回收站');
        } else {
            fm_flash('删除失败：' . $r[1], 'err');
        }
    }
    fm_redirect(fm_back($dir));
}

/** 移动文件/文件夹（跨文件系统时回退为复制+删除） */
function fm_move_path($src, $dst) {
    if (@rename($src, $dst)) return true;
    if (is_dir($src)) {
        if (!@mkdir($dst, 0755, true) && !is_dir($dst)) return false;
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $t = $dst . '/' . substr($item->getPathname(), strlen(rtrim($src, '/')) + 1);
            if ($item->isDir()) { if (!@mkdir($t, 0755, true) && !is_dir($t)) return false; }
            else { if (!@copy($item->getPathname(), $t)) return false; }
        }
        return fm_rrmdir($src);
    }
    return @copy($src, $dst) && @unlink($src);
}

function fm_handle_move() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $to  = fm_sanitize(str_replace('\\', '/', isset($_POST['target']) ? (string)$_POST['target'] : ''));
    if ($rel === '') { fm_flash('无效的路径', 'err'); fm_redirect(fm_back($dir)); }
    $abs  = fm_abs($rel);
    $name = basename($abs);
    if (FM_HIDE_CORE && fm_is_core($name)) { fm_flash('系统文件受保护，禁止移动', 'err'); fm_redirect(fm_back($dir)); }
    if (fm_enc_is_locked_dir($rel)) { fm_log('移动被拦截', $rel . '（文件夹已加密）'); fm_flash('该文件夹已加密，请先解除加密再移动', 'err'); fm_redirect(fm_back($dir)); }
    if (!file_exists($abs)) { fm_flash('目标不存在或已被删除', 'err'); fm_redirect(fm_back($dir)); }

    $tAbs = fm_abs($to);
    if (!is_dir($tAbs)) { fm_flash('目标文件夹不存在：' . ($to === '' ? '根目录' : $to), 'err'); fm_redirect(fm_back($dir)); }
    if (rtrim($tAbs, '/') === rtrim(dirname($abs), '/')) { fm_flash('目标文件夹与当前位置相同', 'err'); fm_redirect(fm_back($dir)); }
    if (is_dir($abs) && strpos(rtrim($tAbs, '/') . '/', rtrim($abs, '/') . '/') === 0) {
        fm_flash('不能把文件夹移动到它自身内部', 'err');
        fm_redirect(fm_back($dir));
    }
    $dest = $tAbs . '/' . $name;
    if (file_exists($dest)) { fm_flash('目标位置已存在同名文件或文件夹', 'err'); fm_redirect(fm_back($dir)); }

    if (!fm_move_path($abs, $dest)) { fm_flash('移动失败，请检查权限', 'err'); fm_redirect(fm_back($dir)); }
    fm_flash('已将 "' . $name . '" 移动到 ' . ($to === '' ? '根目录' : '"' . $to . '"'));
    fm_redirect(fm_back($dir));
}

function fm_handle_changeroot() {
    $cur  = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $path = trim(isset($_POST['rootpath']) ? (string)$_POST['rootpath'] : '');
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();

    /* 需验证当前密码 */
    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect();
    }

    if ($path === '') {
        unset($cfg['root']);   // 恢复为管理器所在目录
    } else {
        $real = realpath($path);
        if (($real === false || !is_dir($real)) && !@mkdir($path, 0755, true)) {
            fm_flash('该文件夹不存在且自动创建失败，请确认服务器绝对路径与权限', 'err');
            fm_redirect();
        }
        $real = realpath($path);
        if ($real === false || !is_dir($real)) { fm_flash('路径无效', 'err'); fm_redirect(); }
        fm_log('根目录变更', $real);
        $cfg['root'] = $real;
    }
    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect();
    }
    fm_flash($path === '' ? '根目录已恢复为管理器所在目录' : '根目录已设置为 ' . $cfg['root']);
    fm_redirect();
}

function fm_handle_changeset() {
    $cur  = isset($_POST['curpass'])  ? (string)$_POST['curpass']  : '';
    $mb   = trim(isset($_POST['maxtext']) ? (string)$_POST['maxtext'] : '');
    $exts = isset($_POST['textexts']) ? (string)$_POST['textexts'] : '';
    $ub   = isset($_POST['upblack']) ? (string)$_POST['upblack'] : '';
    $cfg = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    /* 大小上限：单位 MB，支持小数；留空恢复默认 */
    if ($mb === '') {
        unset($cfg['maxtext']);
    } else {
        $v = (float)$mb;
        if ($v <= 0 || $v > 1024) { fm_flash('大小上限需在 0 ~ 1024 MB 之间', 'err'); fm_redirect(fm_self()); }
        $cfg['maxtext'] = (int)round($v * 1048576);
    }

    /* 可编辑类型：逗号分隔扩展名；留空恢复默认 */
    if (trim(str_replace(array('，', '、'), ',', $exts)) === '') {
        unset($cfg['textexts']);
    } else {
        $parts = explode(',', str_replace(array('，', '、'), ',', $exts));
        $clean = array();
        foreach ($parts as $p) {
            $p = strtolower(trim($p, " \t.*"));
            if ($p !== '' && preg_match('/^[a-z0-9]{1,12}$/', $p)) $clean[] = $p;
        }
        if (!count($clean)) { fm_flash('文件类型格式无效，请填逗号分隔的扩展名（如 txt,md,php）', 'err'); fm_redirect(fm_self()); }
        $cfg['textexts'] = implode(',', $clean);
    }

    /* 上传黑名单（逗号分隔扩展名，留空 = 不限制）：从访问设置迁移至此 */
    if (trim(str_replace(array('，', '、'), ',', $ub)) === '') {
        unset($cfg['upblack']);
    } else {
        $clean = array();
        foreach (explode(',', str_replace(array('，', '、'), ',', $ub)) as $p) {
            $p = strtolower(trim($p, " \t.*"));
            if ($p !== '' && preg_match('/^[a-z0-9]{1,12}$/', $p)) $clean[] = $p;
        }
        if (!count($clean)) { fm_flash('上传黑名单格式无效，请填逗号分隔的扩展名（如 php,exe）', 'err'); fm_redirect(fm_self()); }
        $cfg['upblack'] = implode(',', $clean);
    }

    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_log('查看与编辑设置更新', '黑名单：' . (isset($cfg['upblack']) ? $cfg['upblack'] : '无'));
    fm_flash('查看与编辑设置已更新');
    fm_redirect(fm_self());
}

function fm_handle_changeemail() {
    $cur = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $em  = trim(isset($_POST['email']) ? (string)$_POST['email'] : '');
    $cfg = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    if ($em === '') {
        unset($cfg['email']);   // 清空 = 解除绑定，登录恢复为用户名+密码
        $msg = '邮箱绑定已解除，登录恢复为用户名+密码';
    } else {
        $em2 = fm_safe_email($em);
        if ($em2 === '') { fm_flash('邮箱格式无效，请检查后重试', 'err'); fm_redirect(fm_self()); }
        $cfg['email'] = $em2;
        fm_log('绑定邮箱', $em2);
        $msg = '邮箱已绑定：' . $em2 . '，下次登录请使用邮箱+密码';
    }
    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_flash($msg);
    fm_redirect(fm_self());
}

function fm_handle_changeguest() {
    $cur  = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $on   = isset($_POST['guest']) && $_POST['guest'] === '1';
    $cfg = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    /* 上传黑名单已迁移至「查看与编辑」设置（fm_handle_changeset） */

    $cfg['guest'] = $on ? 1 : 0;
    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_log('访问设置更新', '游客：' . ($on ? '开' : '关'));
    fm_flash('访问设置已更新' . (!$on ? '（游客模式已关闭）' : ''));
    fm_redirect(fm_self());
}

function fm_handle_changehide() {
    $cur = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $raw = isset($_POST['hidelist']) ? (string)$_POST['hidelist'] : '';
    $cfg = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $clean = array();
    foreach ($lines as $l) {
        $l = fm_safe_filename($l);
        if ($l === '' || substr_count($l, '*') > 4) continue;   /* 防御：限制通配符数量，防病态正则拖慢列表 */
        $clean[] = $l;
        if (count($clean) >= 200) break;
    }
    if (!count($clean)) {
        unset($cfg['hide']);   // 清空恢复默认
    } else {
        $cfg['hide'] = array_values(array_unique($clean));
    }
    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_flash(count($clean) ? '文件屏蔽列表已更新（自定义 ' . count($clean) . ' 项）' : '文件屏蔽列表已恢复默认');
    fm_redirect(fm_self());
}

/** 文件夹加密：添加 / 解除（需验证管理密码） */
function fm_handle_changeenc() {
    $cur  = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $op   = isset($_POST['op']) ? (string)$_POST['op'] : 'add';
    $path = fm_sanitize(isset($_POST['encpath']) ? (string)$_POST['encpath'] : '');
    $pwd  = isset($_POST['encpass']) ? (string)$_POST['encpass'] : '';
    $cfg  = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    $list = (!empty($cfg['enc']) && is_array($cfg['enc'])) ? $cfg['enc'] : array();
    if ($op === 'del') {
        if ($path === '' || !isset($list[$path])) { fm_flash('该文件夹并未加密', 'err'); fm_redirect(fm_self()); }
        unset($list[$path]);
        $msg = '已解除加密：' . $path;
        fm_log('解除文件夹加密', $path);
    } else {
        if ($path === '')                 { fm_flash('请填写要加密的文件夹路径', 'err'); fm_redirect(fm_self()); }
        if (!is_dir(fm_abs($path)))       { fm_flash('文件夹不存在：' . $path, 'err'); fm_redirect(fm_self()); }
        if (strlen($pwd) < 4)             { fm_flash('访问密码至少 4 位', 'err'); fm_redirect(fm_self()); }
        if (strlen($pwd) > 128)           { fm_flash('访问密码过长（最多 128 字符）', 'err'); fm_redirect(fm_self()); }
        if (!isset($list[$path]) && count($list) >= 50) { fm_flash('加密文件夹数量已达上限（50 个）', 'err'); fm_redirect(fm_self()); }
        $new = !isset($list[$path]);
        $list[$path] = password_hash($pwd, PASSWORD_DEFAULT);
        $msg = $new ? '文件夹已加密：' . $path : '访问密码已更新：' . $path;
        fm_log($new ? '文件夹加密' : '更新文件夹密码', $path);
    }

    if (count($list)) $cfg['enc'] = $list; else unset($cfg['enc']);
    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_flash($msg);
    fm_redirect(fm_self());
}

/** 闲置自动登出时长设置（分钟，0 = 关闭，留空 = 恢复默认 30 分钟） */
function fm_handle_changeidle() {
    $cur  = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    $val  = trim(isset($_POST['idletime']) ? (string)$_POST['idletime'] : '');
    $unit = isset($_POST['idleunit']) ? (string)$_POST['idleunit'] : 'h';
    $cfg = fm_config();
    if ($cfg === null) fm_redirect(fm_self());

    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self());
    }

    if ($val === '') {
        unset($cfg['idletime']);
        $msg = '闲置自动登出已恢复默认（12 小时）';
    } else {
        if (!preg_match('/^\d+$/', $val)) { fm_flash('时长需为非负整数', 'err'); fm_redirect(fm_self()); }
        $unitSec = array('h' => 3600, 'm' => 60, 'd' => 86400);
        if (!isset($unitSec[$unit])) $unit = 'h';
        $sec = (int)$val * $unitSec[$unit];
        if ($sec > 86400 * 30) { fm_flash('时长不能超过 30 天', 'err'); fm_redirect(fm_self()); }
        if ($sec === 0) { $cfg['idletime'] = 0; $msg = '闲置自动登出已关闭'; }
        else { $cfg['idletime'] = $sec; $msg = '闲置自动登出已设为 ' . $val . ($unit === 'h' ? ' 小时' : ($unit === 'd' ? ' 天' : ' 分钟')); }
    }

    if (!fm_save_config($cfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect(fm_self());
    }
    fm_log('闲置登出设置更新', $msg);
    fm_flash($msg);
    fm_redirect(fm_self());
}

/** 游客提交文件夹访问密码（无需登录；失败延迟响应防爆） */
function fm_handle_unlock() {
    $rel = fm_sanitize(isset($_POST['encpath']) ? (string)$_POST['encpath'] : '');
    $to  = fm_sanitize(isset($_POST['to']) ? (string)$_POST['to'] : '');
    $pwd = isset($_POST['encpass']) ? (string)$_POST['encpass'] : '';
    if ($rel === '' || !fm_enc_is_locked_dir($rel)) fm_redirect();
    if (!fm_enc_verify($rel, $pwd)) {
        usleep(100000);
        fm_log('文件夹解锁失败', $rel);
        fm_flash('访问密码不正确', 'err');
        fm_redirect(fm_self() . '?unlock=' . urlencode($rel) . ($to !== '' ? '&to=' . urlencode($to) : ''));
    }
    fm_enc_unlock($rel);
    fm_log('文件夹解锁成功', $rel);
    /* 目标必须在该文件夹内，否则回到文件夹本身 */
    $okTo = ($to === $rel || strpos($to . '/', $rel . '/') === 0);
    $dest = $okTo ? $to : $rel;
    fm_flash('已解锁：' . $rel);
    fm_redirect(is_dir(fm_abs($dest)) ? fm_back($dest) : fm_self() . '?view=' . urlencode($dest));
}

function fm_handle_newfile() {
    $dir  = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $name = fm_safe_filename(isset($_POST['name']) ? (string)$_POST['name'] : '');
    if ($name === '') { fm_flash('文件名不能为空', 'err'); fm_redirect(fm_back($dir)); }
    if (FM_HIDE_CORE && fm_is_core($name)) { fm_flash('该名称为系统保留，请换一个', 'err'); fm_redirect(fm_back($dir)); }
    if (fm_write_blocked($name)) { fm_log('新建被拦截', ($dir === '' ? '' : $dir . '/') . $name . '（命中黑名单/受保护名）'); fm_flash('该文件类型在上传黑名单中，禁止新建', 'err'); fm_redirect(fm_back($dir)); }
    $target = fm_abs($dir === '' ? $name : $dir . '/' . $name);
    if (file_exists($target)) {
        fm_flash('同名文件已存在', 'err');
    } elseif (@touch($target)) {
        fm_log('新建文件', $name);
        fm_flash('文件 "' . $name . '" 创建成功，可点击编辑写入内容');
    } else {
        fm_flash('创建失败，请检查目录写权限', 'err');
    }
    fm_redirect(fm_back($dir));
}

function fm_handle_copy() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $to  = fm_sanitize(str_replace('\\', '/', isset($_POST['target']) ? (string)$_POST['target'] : ''));
    if ($rel === '') { fm_flash('无效的路径', 'err'); fm_redirect(fm_back($dir)); }
    $abs  = fm_abs($rel);
    $name = basename($abs);
    if (!file_exists($abs)) { fm_flash('目标不存在或已被删除', 'err'); fm_redirect(fm_back($dir)); }
    if (fm_write_blocked($name)) { fm_flash('该文件类型受保护，禁止复制', 'err'); fm_redirect(fm_back($dir)); }

    $tAbs = fm_abs($to);
    if (!is_dir($tAbs)) { fm_flash('目标文件夹不存在：' . ($to === '' ? '根目录' : $to), 'err'); fm_redirect(fm_back($dir)); }
    $dest = $tAbs . '/' . $name;
    if (file_exists($dest)) { fm_flash('目标位置已存在同名文件或文件夹', 'err'); fm_redirect(fm_back($dir)); }

    if (!fm_copy_path($abs, $dest)) { fm_flash('复制失败，请检查权限', 'err'); fm_redirect(fm_back($dir)); }
    fm_log('复制', $rel . ' → ' . ($to === '' ? '根目录' : $to));
    fm_flash('已将 "' . $name . '" 复制到 ' . ($to === '' ? '根目录' : '"' . $to . '"'));
    fm_redirect(fm_back($dir));
}

function fm_handle_batchdelete() {
    $dir   = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $ok = 0; $fail = 0;
    foreach ($paths as $p) {
        $rel = fm_sanitize((string)$p);
        if ($rel === '') continue;
        $abs = fm_abs($rel);
        if (fm_is_core(basename($abs))) { $fail++; continue; }
        if (!file_exists($abs)) continue;
        $isDirDel = is_dir($abs);
        $r = fm_trash_put($rel);
        if ($r[0]) { $ok++; fm_log($isDirDel ? '删除文件夹' : '删除文件', $rel . '（移入回收站）'); } else $fail++;
    }
    fm_log('批量删除', '移入回收站成功 ' . $ok . ' 个，失败 ' . $fail . ' 个');
    fm_flash("批量删除完成：已移入回收站 {$ok} 个，失败 {$fail} 个", $fail ? 'warn' : 'ok');
    fm_redirect(fm_back($dir));
}


/* ============================================================
 *  回收站
 * ========================================================== */

function fm_trash_root() { return fm_root() . '/.trash'; }

function fm_trash_ensure() {
    $d = fm_trash_root();
    if (!is_dir($d) && !@mkdir($d, 0755, true)) return '';
    return is_dir($d) ? $d : '';
}

function fm_path_size($p) {
    if (is_file($p)) return (int)@filesize($p);
    if (!is_dir($p)) return 0;
    $sum = 0;
    try {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) { if ($f->isFile()) $sum += (int)$f->getSize(); }
    } catch (Throwable $e) {}
    return $sum;
}

function fm_trash_id_valid($id) {
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{4,80}$/', $id);
}

/** 把相对路径移入回收站；返回 [成功, 回收站ID或错误信息] */
function fm_trash_put($rel) {
    $rel = fm_sanitize($rel);
    if ($rel === '') return array(false, '无效的路径');
    $parts = explode('/', $rel);
    if (in_array('.trash', $parts, true)) return array(false, '回收站目录受保护');
    $abs = fm_abs($rel);
    if ($abs === '' || !file_exists($abs)) return array(false, '目标不存在');
    $name = basename($abs);
    if (FM_HIDE_CORE && fm_is_core($name)) return array(false, '系统文件受保护，禁止删除');
    if (strcasecmp($name, '.trash') === 0) return array(false, '回收站目录受保护');
    $root = fm_trash_ensure();
    if ($root === '') return array(false, '无法创建回收站');
    $id = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $entry = $root . '/' . $id;
    if (!@mkdir($entry, 0755, true)) return array(false, '无法创建回收站条目');
    if (!fm_move_path($abs, $entry . '/data')) { @rmdir($entry); return array(false, '移入回收站失败'); }
    $meta = array(
        'id' => $id,
        'name' => $name,
        'root_rel' => $rel,
        'is_dir' => is_dir($entry . '/data') ? 1 : 0,
        'size' => fm_path_size($entry . '/data'),
        'deleted_at' => date('Y-m-d H:i:s'),
        'deleted_by' => fm_current_user(),
    );
    @file_put_contents($entry . '/meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return array(true, $id);
}

function fm_trash_list() {
    $root = fm_trash_root();
    if (!is_dir($root)) return array();
    $out = array();
    $names = @scandir($root);
    if (!is_array($names)) return array();
    foreach ($names as $id) {
        if ($id === '.' || $id === '..' || !fm_trash_id_valid($id)) continue;
        $entry = $root . '/' . $id;
        if (!is_dir($entry) || !file_exists($entry . '/data')) continue;
        $meta = array();
        $mf = $entry . '/meta.json';
        if (is_file($mf)) $meta = @json_decode((string)@file_get_contents($mf), true);
        if (!is_array($meta)) $meta = array();
        $meta['id'] = $id;
        $meta['name'] = isset($meta['name']) && $meta['name'] !== '' ? (string)$meta['name'] : '未知文件';
        $meta['root_rel'] = isset($meta['root_rel']) && $meta['root_rel'] !== '' ? (string)$meta['root_rel'] : $meta['name'];
        $meta['is_dir'] = is_dir($entry . '/data') ? 1 : 0;
        $meta['size'] = fm_path_size($entry . '/data');
        $meta['deleted_at'] = isset($meta['deleted_at']) ? (string)$meta['deleted_at'] : date('Y-m-d H:i:s', (int)@filemtime($entry));
        $meta['deleted_by'] = isset($meta['deleted_by']) ? (string)$meta['deleted_by'] : '';
        $out[] = $meta;
    }
    usort($out, function ($a, $b) { return strcmp((string)$b['deleted_at'], (string)$a['deleted_at']); });
    return $out;
}

function fm_trash_restore($id) {
    if (!fm_trash_id_valid($id)) return false;
    $entry = fm_trash_root() . '/' . $id;
    if (!is_dir($entry) || !file_exists($entry . '/data')) return false;
    $meta = array();
    if (is_file($entry . '/meta.json')) $meta = @json_decode((string)@file_get_contents($entry . '/meta.json'), true);
    if (!is_array($meta)) $meta = array();
    $rel = isset($meta['root_rel']) ? fm_sanitize((string)$meta['root_rel']) : '';
    if ($rel === '') $rel = fm_safe_filename(isset($meta['name']) ? (string)$meta['name'] : 'restored');
    if ($rel === '' || in_array('.trash', explode('/', $rel), true)) return false;
    $target = fm_abs($rel);
    if ($target === '') return false;
    if (file_exists($target)) $target = fm_unique_path($target);
    $parent = dirname($target);
    if (!is_dir($parent) && !@mkdir($parent, 0755, true)) return false;
    if (!fm_move_path($entry . '/data', $target)) return false;
    fm_rrmdir($entry);
    return true;
}

function fm_trash_purge($id) {
    if (!fm_trash_id_valid($id)) return false;
    $entry = fm_trash_root() . '/' . $id;
    if (!is_dir($entry)) return false;
    return fm_rrmdir($entry);
}

function fm_handle_trashrestore() {
    $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
    $ok = fm_trash_restore($id);
    if ($ok) { fm_log('回收站恢复', $id); fm_flash('已恢复到原位置'); }
    else fm_flash('恢复失败', 'err');
    fm_redirect(fm_self() . '?trash=1');
}

function fm_handle_trashdelete() {
    $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
    $ok = fm_trash_purge($id);
    if ($ok) { fm_log('回收站彻底删除', $id); fm_flash('已彻底删除'); }
    else fm_flash('删除失败', 'err');
    fm_redirect(fm_self() . '?trash=1');
}

function fm_handle_trashempty() {
    $list = fm_trash_list();
    $ok = 0;
    foreach ($list as $it) { if (fm_trash_purge($it['id'])) $ok++; }
    fm_log('清空回收站', '删除 ' . $ok . ' 项');
    fm_flash('回收站已清空（' . $ok . ' 项）');
    fm_redirect(fm_self() . '?trash=1');
}

/* ============================================================
 *  纯 PHP QR 码生成（字节模式，纠错等级 L，版本 1–15，无外部依赖）
 * ========================================================== */

function fm_qr_gf_mul($x, $y) {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $hi = ($z >> 7) & 1;
        $z = ($z << 1) & 0xFF;
        if ($hi) $z ^= 0x1D;
        if (($y >> $i) & 1) $z ^= $x;
    }
    return $z & 0xFF;
}

function fm_qr_rs_generator($degree) {
    $poly = array(1);
    $root = 1;
    for ($i = 0; $i < $degree; $i++) {
        $next = array_fill(0, count($poly) + 1, 0);
        $n = count($poly);
        for ($j = 0; $j < $n; $j++) {
            $next[$j] ^= fm_qr_gf_mul($poly[$j], $root);
            $next[$j + 1] ^= $poly[$j];
        }
        $poly = $next;
        $root = fm_qr_gf_mul($root, 0x02);
    }
    return array_reverse($poly);   // 最高次项在前（首项为 1），供余数计算使用
}

function fm_qr_rs_rem($data, $gen) {
    $d = count($gen) - 1;
    $res = array_fill(0, $d, 0);
    foreach ($data as $b) {
        $factor = $b ^ $res[0];
        array_shift($res);
        $res[] = 0;
        for ($i = 0; $i < $d; $i++) {
            $res[$i] ^= fm_qr_gf_mul($gen[$i + 1], $factor);
        }
    }
    return $res;
}

function fm_qr_push_bits(&$bits, $val, $n) {
    for ($i = $n - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1;
}

function fm_qr_l_table() {
    return array(
        1  => array(26,  7,  array(19)),
        2  => array(44,  10, array(34)),
        3  => array(70,  15, array(55)),
        4  => array(100, 20, array(80)),
        5  => array(134, 26, array(108)),
        6  => array(172, 18, array(68, 68)),
        7  => array(196, 20, array(78, 78)),
        8  => array(242, 24, array(97, 97)),
        9  => array(292, 30, array(116, 116)),
        10 => array(346, 18, array(68, 68, 69, 69)),
        11 => array(404, 20, array(81, 81, 81, 81)),
        12 => array(466, 24, array(92, 92, 93, 93)),
        13 => array(532, 26, array(107, 107, 107, 107)),
        14 => array(581, 30, array(115, 115, 115, 116)),
        15 => array(655, 22, array(87, 87, 87, 87, 87, 88)),
    );
}

function fm_qr_align_positions($ver) {
    $map = array(
        1 => array(), 2 => array(6, 18), 3 => array(6, 22), 4 => array(6, 26),
        5 => array(6, 30), 6 => array(6, 34), 7 => array(6, 22, 38),
        8 => array(6, 24, 42), 9 => array(6, 26, 46), 10 => array(6, 28, 50),
        11 => array(6, 30, 54), 12 => array(6, 32, 58), 13 => array(6, 34, 62),
        14 => array(6, 26, 46, 66), 15 => array(6, 26, 48, 70),
    );
    return isset($map[$ver]) ? $map[$ver] : array();
}

function fm_qr_format_bits($mask) {
    $data = (1 << 3) | $mask;   // ECC L = 01
    $rem = $data;
    for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
    return (($data << 10) | ($rem & 0x3FF)) ^ 0x5412;
}

function fm_qr_version_bits($ver) {
    $rem = $ver;
    for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
    return ($ver << 12) | ($rem & 0xFFF);
}

function fm_qr_mask_hit($mask, $x, $y) {
    switch ($mask) {
        case 0: return (($x + $y) & 1) === 0;
        case 1: return ($y & 1) === 0;
        case 2: return $x % 3 === 0;
        case 3: return ($x + $y) % 3 === 0;
        case 4: return ((intdiv($x, 3) + intdiv($y, 2)) & 1) === 0;
        case 5: return (($x * $y) % 2 + ($x * $y) % 3) === 0;
        case 6: return ((($x * $y) % 2 + ($x * $y) % 3) & 1) === 0;
        default: return ((($x + $y) % 2 + ($x * $y) % 3) & 1) === 0;
    }
}

function fm_qr_penalty($m) {
    $n = count($m);
    $score = 0;
    $pat1 = array(1,0,1,1,1,0,1,0,0,0,0);
    $pat2 = array(0,0,0,0,1,0,1,1,1,0,1);
    for ($y = 0; $y < $n; $y++) {
        $run = 1;
        for ($x = 1; $x < $n; $x++) {
            if ($m[$y][$x] === $m[$y][$x - 1]) {
                $run++;
                if ($run === 5) $score += 3;
                elseif ($run > 5) $score++;
            } else $run = 1;
        }
    }
    for ($x = 0; $x < $n; $x++) {
        $run = 1;
        for ($y = 1; $y < $n; $y++) {
            if ($m[$y][$x] === $m[$y - 1][$x]) {
                $run++;
                if ($run === 5) $score += 3;
                elseif ($run > 5) $score++;
            } else $run = 1;
        }
    }
    for ($y = 0; $y < $n - 1; $y++) {
        for ($x = 0; $x < $n - 1; $x++) {
            $c = $m[$y][$x];
            if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $score += 3;
        }
    }
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x <= $n - 11; $x++) {
            $a = true; $b = true;
            for ($k = 0; $k < 11; $k++) {
                if ($m[$y][$x + $k] !== $pat1[$k]) $a = false;
                if ($m[$y][$x + $k] !== $pat2[$k]) $b = false;
                if (!$a && !$b) break;
            }
            if ($a) $score += 40;
            if ($b) $score += 40;
        }
    }
    for ($x = 0; $x < $n; $x++) {
        for ($y = 0; $y <= $n - 11; $y++) {
            $a = true; $b = true;
            for ($k = 0; $k < 11; $k++) {
                if ($m[$y + $k][$x] !== $pat1[$k]) $a = false;
                if ($m[$y + $k][$x] !== $pat2[$k]) $b = false;
                if (!$a && !$b) break;
            }
            if ($a) $score += 40;
            if ($b) $score += 40;
        }
    }
    $dark = 0;
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if ($m[$y][$x] === 1) $dark++;
    $total = $n * $n;
    $score += intdiv(abs($dark * 20 - $total * 10), $total) * 10;
    return $score;
}

/** 生成 QR 矩阵（0/1），失败返回 null */
function fm_qr_matrix($text) {
    $bytes = array_values(unpack('C*', (string)$text));
    $len = count($bytes);
    $table = fm_qr_l_table();
    $version = 0;
    $cap = 0;
    for ($v = 1; $v <= 15; $v++) {
        $blocks = $table[$v][2];
        $sum = 0;
        foreach ($blocks as $b) $sum += $b;
        $ccBits = $v <= 9 ? 8 : 16;
        if (4 + $ccBits + 8 * $len <= $sum * 8) { $version = $v; $cap = $sum; break; }
    }
    if ($version === 0) return null;
    $blocks = $table[$version][2];
    $ecLen = $table[$version][1];

    /* 数据码字 */
    $bits = array();
    fm_qr_push_bits($bits, 4, 4);
    fm_qr_push_bits($bits, $len, $version <= 9 ? 8 : 16);
    foreach ($bytes as $b) fm_qr_push_bits($bits, $b, 8);
    $maxBits = $cap * 8;
    $term = min(4, $maxBits - count($bits));
    for ($i = 0; $i < $term; $i++) $bits[] = 0;
    while (count($bits) % 8 !== 0) $bits[] = 0;
    $data = array();
    for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
        $b = 0;
        for ($j = 0; $j < 8; $j++) $b = ($b << 1) | $bits[$i + $j];
        $data[] = $b;
    }
    $padIdx = 0;
    while (count($data) < $cap) { $data[] = ($padIdx % 2 === 0) ? 0xEC : 0x11; $padIdx++; }

    /* 分块 + RS + 交织 */
    $gen = fm_qr_rs_generator($ecLen);
    $blocksData = array(); $blocksEc = array();
    $off = 0;
    foreach ($blocks as $blen) {
        $blk = array_slice($data, $off, $blen);
        $off += $blen;
        $blocksData[] = $blk;
        $blocksEc[] = fm_qr_rs_rem($blk, $gen);
    }
    $codewords = array();
    $maxData = max($blocks);
    for ($i = 0; $i < $maxData; $i++) {
        foreach ($blocksData as $blk) if (isset($blk[$i])) $codewords[] = $blk[$i];
    }
    for ($i = 0; $i < $ecLen; $i++) {
        foreach ($blocksEc as $ec) $codewords[] = $ec[$i];
    }

    $size = 17 + 4 * $version;
    $m = array_fill(0, $size, array_fill(0, $size, 0));
    $fn = array_fill(0, $size, array_fill(0, $size, 0));
    $set = function ($r, $c, $val) use (&$m, &$fn, $size) {
        if ($r >= 0 && $r < $size && $c >= 0 && $c < $size) { $m[$r][$c] = $val ? 1 : 0; $fn[$r][$c] = 1; }
    };
    /* 定位图形 */
    foreach (array(array(0, 0), array(0, $size - 7), array($size - 7, 0)) as $pos) {
        list($r0, $c0) = $pos;
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $r0 + $dr; $c = $c0 + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) continue;
                $d = max(abs($dr - 3), abs($dc - 3));
                $set($r, $c, ($d <= 3 && $d !== 2) ? 1 : 0);
            }
        }
    }
    /* 时序图形 */
    for ($i = 0; $i < $size; $i++) {
        $val = ($i % 2 === 0) ? 1 : 0;
        if (!$fn[6][$i]) $set(6, $i, $val);
        if (!$fn[$i][6]) $set($i, 6, $val);
    }
    /* 校正图形 */
    $ap = fm_qr_align_positions($version);
    $apn = count($ap);
    foreach ($ap as $i => $ar) {
        foreach ($ap as $j => $ac) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $apn - 1) || ($i === $apn - 1 && $j === 0)) continue;
            for ($dr = -2; $dr <= 2; $dr++) {
                for ($dc = -2; $dc <= 2; $dc++) {
                    $d = max(abs($dr), abs($dc));
                    $set($ar + $dr, $ac + $dc, ($d !== 1) ? 1 : 0);
                }
            }
        }
    }
    /* 暗模块 */
    $set(4 * $version + 9, 8, 1);
    /* 格式信息区域占位 */
    for ($i = 0; $i <= 8; $i++) { if (!$fn[8][$i]) $set(8, $i, 0); if (!$fn[$i][8]) $set($i, 8, 0); }
    for ($i = 0; $i < 8; $i++) { if (!$fn[8][$size - 1 - $i]) $set(8, $size - 1 - $i, 0); if (!$fn[$size - 1 - $i][8]) $set($size - 1 - $i, 8, 0); }
    /* 版本信息区域 */
    if ($version >= 7) {
        $vbits = fm_qr_version_bits($version);
        for ($i = 0; $i < 18; $i++) {
            $bit = ($vbits >> $i) & 1;
            $a = $size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $set($b, $a, $bit);
            $set($a, $b, $bit);
        }
    }
    /* 数据填充 */
    $bitIdx = 0;
    $totalBits = count($codewords) * 8;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        $upward = ((($right + 1) & 2) === 0);
        for ($vert = 0; $vert < $size; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = $upward ? $size - 1 - $vert : $vert;
                if ($fn[$y][$x]) continue;
                $v = 0;
                if ($bitIdx < $totalBits) {
                    $v = ($codewords[intdiv($bitIdx, 8)] >> (7 - ($bitIdx % 8))) & 1;
                    $bitIdx++;
                }
                $m[$y][$x] = $v;
            }
        }
    }
    /* 掩码选择 */
    $best = null; $bestScore = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $t = $m;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!$fn[$y][$x] && fm_qr_mask_hit($mask, $x, $y)) $t[$y][$x] ^= 1;
            }
        }
        $fmt = fm_qr_format_bits($mask);
        for ($i = 0; $i <= 5; $i++) $t[$i][8] = ($fmt >> $i) & 1;
        $t[7][8] = ($fmt >> 6) & 1;
        $t[8][8] = ($fmt >> 7) & 1;
        $t[8][7] = ($fmt >> 8) & 1;
        for ($i = 9; $i < 15; $i++) $t[8][14 - $i] = ($fmt >> $i) & 1;
        for ($i = 0; $i < 8; $i++) $t[8][$size - 1 - $i] = ($fmt >> $i) & 1;
        for ($i = 8; $i < 15; $i++) $t[$size - 15 + $i][8] = ($fmt >> $i) & 1;
        $t[$size - 8][8] = 1;
        $sc = fm_qr_penalty($t);
        if ($sc < $bestScore) { $bestScore = $sc; $best = $t; }
    }
    return $best;
}

/** 生成内联 SVG 二维码（白底黑码，含 4 模块静区） */
function fm_qr_svg($text, $pixel = 4) {
    $m = fm_qr_matrix($text);
    if ($m === null) return '';
    $n = count($m);
    $q = 4;
    $dim = $n + $q * 2;
    $path = '';
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($m[$y][$x] === 1) $path .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
        }
    }
    $px = $dim * $pixel;
    return '<svg class="fm-qr-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges" role="img" aria-label="TOTP 二维码">'
         . '<rect width="' . $dim . '" height="' . $dim . '" fill="#ffffff"/>'
         . '<path d="' . $path . '" fill="#000000"/></svg>';
}

/* ============================================================
 *  TOTP 两步验证
 * ========================================================== */

function fm_b32_encode($data) {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($data); $i < $n; $i++) $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    $out = '';
    for ($i = 0, $n = strlen($bits); $i < $n; $i += 5) {
        $chunk = substr($bits, $i, 5);
        $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function fm_b32_decode($s) {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Z2-7]/i', '', (string)$s));
    $bits = '';
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $pos = strpos($alpha, $s[$i]);
        if ($pos === false) continue;
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0, $n = strlen($bits); $i + 8 <= $n; $i += 8) $out .= chr(bindec(substr($bits, $i, 8)));
    return $out;
}

function fm_totp_new_secret() { return fm_b32_encode(random_bytes(20)); }

function fm_totp_code($secret, $step = null, $digits = 6) {
    if ($step === null) $step = (int)floor(time() / 30);
    $key = fm_b32_decode($secret);
    $bin = hash_hmac('sha1', pack('N', 0) . pack('N', (int)$step), $key, true);
    $off = ord($bin[19]) & 0x0f;
    $part = ((ord($bin[$off]) & 0x7f) << 24) | ((ord($bin[$off + 1]) & 0xff) << 16)
          | ((ord($bin[$off + 2]) & 0xff) << 8) | (ord($bin[$off + 3]) & 0xff);
    $mod = (int)pow(10, $digits);
    return str_pad((string)($part % $mod), $digits, '0', STR_PAD_LEFT);
}

function fm_totp_verify($secret, $code) {
    $code = preg_replace('/\D/', '', (string)$code);
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = (int)floor(time() / 30);
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(fm_totp_code($secret, $now + $i), $code)) return true;
    }
    return false;
}

function fm_totp_enabled() {
    $cfg = fm_config();
    return !empty($cfg['totp_enabled']) && !empty($cfg['totp_secret']);
}

function fm_totp_uri($secret, $user) {
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'filemanager';
    return 'otpauth://totp/' . rawurlencode(FM_TITLE . ':' . $user) . '?secret=' . rawurlencode($secret)
         . '&issuer=' . rawurlencode(FM_TITLE) . '&digits=6&period=30';
}

/** 两步验证信任时长（秒）；默认 7 天，0 = 不信任（每次登录均需验证码） */
function fm_totp_trust_ttl() {
    $cfg = fm_config();
    if (!is_array($cfg) || !isset($cfg['totp_trust'])) return FM_TOTP_TRUST_DEFAULT;
    $v = (int)$cfg['totp_trust'];
    if ($v < 0) $v = 0;
    if ($v > FM_TOTP_TRUST_MAX) $v = FM_TOTP_TRUST_MAX;
    return $v;
}

/** 信任 Cookie 的签名密钥：会话令牌或 TOTP 密钥变化后旧信任自动失效 */
function fm_totp_trust_key() {
    $cfg = fm_config();
    if (!is_array($cfg) || empty($cfg['sesskey']) || empty($cfg['totp_secret'])) return '';
    return hash_hmac('sha256', 'fm-totp-trust-v1', (string)$cfg['sesskey'] . '|' . (string)$cfg['totp_secret'], true);
}

function fm_totp_trust_sign($exp) {
    $key = fm_totp_trust_key();
    if ($key === '') return '';
    return hash_hmac('sha256', 'trust|' . (int)$exp, $key);
}

/** 当前浏览器信任到期时间（Unix 时间戳）；未信任 / 签名无效 / 已过期返回 0 */
function fm_totp_trust_expiry() {
    if (empty($_COOKIE['FM_TOTP_TRUST'])) return 0;
    $raw = (string)$_COOKIE['FM_TOTP_TRUST'];
    $parts = explode('.', $raw, 2);
    if (count($parts) !== 2 || !preg_match('/^\d+$/', $parts[0])) return 0;
    $exp = (int)$parts[0];
    if ($exp <= time()) return 0;
    $sig = fm_totp_trust_sign($exp);
    if ($sig === '' || !hash_equals($sig, $parts[1])) return 0;
    return $exp;
}

function fm_totp_trust_remaining() {
    $exp = fm_totp_trust_expiry();
    return $exp > time() ? $exp - time() : 0;
}

/** 为当前浏览器签发两步验证信任 Cookie（调用前需确保 TOTP 已启用或刚启用） */
function fm_totp_trust_set($ttl = null) {
    if ($ttl === null) $ttl = fm_totp_trust_ttl();
    $ttl = max(0, min(FM_TOTP_TRUST_MAX, (int)$ttl));
    if ($ttl <= 0) { fm_totp_trust_clear(); return 0; }
    $exp = time() + $ttl;
    $sig = fm_totp_trust_sign($exp);
    if ($sig === '') return 0;
    $val = $exp . '.' . $sig;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if (PHP_VERSION_ID >= 70300) {
        setcookie('FM_TOTP_TRUST', $val, array(
            'expires'  => $exp,
            'path'     => fm_cookie_path(),
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $secure,
        ));
    } else {
        setcookie('FM_TOTP_TRUST', $val, $exp, fm_cookie_path(), '', $secure, true);
    }
    $_COOKIE['FM_TOTP_TRUST'] = $val;
    return $exp;
}

/** 清除当前浏览器的信任 Cookie */
function fm_totp_trust_clear() {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if (!headers_sent()) {
        if (PHP_VERSION_ID >= 70300) {
            setcookie('FM_TOTP_TRUST', '', array(
                'expires'  => time() - 3600,
                'path'     => fm_cookie_path(),
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => $secure,
            ));
        } else {
            setcookie('FM_TOTP_TRUST', '', time() - 3600, fm_cookie_path(), '', $secure, true);
        }
    }
    unset($_COOKIE['FM_TOTP_TRUST']);
}

/** 秒数格式化为简短中文时长（如 7 天 / 2 小时 / 30 分钟） */
function fm_format_duration($sec) {
    $sec = max(0, (int)$sec);
    if ($sec === 0) return '0 秒';
    if ($sec % 86400 === 0) return (int)($sec / 86400) . ' 天';
    if ($sec % 3600 === 0)  return (int)($sec / 3600) . ' 小时';
    if ($sec % 60 === 0)    return (int)($sec / 60) . ' 分钟';
    return $sec . ' 秒';
}

/** 秒数格式化为倒计时（如 6 天 23:59:59 / 02:03:04） */
function fm_format_countdown($sec) {
    $sec = max(0, (int)$sec);
    $d = intdiv($sec, 86400);
    $h = intdiv($sec % 86400, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    $t = sprintf('%02d:%02d:%02d', $h, $m, $s);
    return $d > 0 ? $d . ' 天 ' . $t : $t;
}

/* ============================================================
 *  操作日志增强：筛选 / 分页 / 导出 / 清理
 * ========================================================== */

function fm_log_retention_days() {
    $cfg = fm_config();
    if (!is_array($cfg) || !isset($cfg['logretention'])) return 30;
    return max(0, (int)$cfg['logretention']);
}

function fm_log_all_entries() {
    $file = fm_log_file();
    if (!is_file($file)) return array();
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return array();
    $out = array();
    foreach ($lines as $l) {
        if (!isset($l[0]) || $l[0] !== '{') continue;
        $d = json_decode($l, true);
        if (is_array($d)) $out[] = $d;
    }
    return $out;
}

function fm_log_prune() {
    $days = fm_log_retention_days();
    if ($days <= 0) return;
    $file = fm_log_file();
    if (!is_file($file)) return;
    $cutoff = time() - $days * 86400;
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return;
    $keep = array();
    $removed = 0;
    foreach ($lines as $l) {
        if (!isset($l[0]) || $l[0] !== '{') continue;
        $d = json_decode($l, true);
        if (!is_array($d)) continue;
        $ts = isset($d['t']) ? strtotime((string)$d['t']) : false;
        if ($ts !== false && $ts < $cutoff) { $removed++; continue; }
        $keep[] = $l;
    }
    if ($removed > 0) {
        @file_put_contents($file, FM_LOG_HDR . "\n" . ($keep ? implode("\n", $keep) . "\n" : ''), LOCK_EX);
    }
}

function fm_log_query($filters, $limit = 50, $offset = 0) {
    $all = fm_log_all_entries();
    $user = isset($filters['user']) ? trim((string)$filters['user']) : '';
    $ip = isset($filters['ip']) ? trim((string)$filters['ip']) : '';
    $action = isset($filters['action']) ? trim((string)$filters['action']) : '';
    $q = isset($filters['q']) ? trim((string)$filters['q']) : '';
    $from = isset($filters['from']) ? trim((string)$filters['from']) : '';
    $to = isset($filters['to']) ? trim((string)$filters['to']) : '';
    $out = array();
    for ($i = count($all) - 1; $i >= 0; $i--) {
        $d = $all[$i];
        if ($user !== '' && stripos(isset($d['user']) ? (string)$d['user'] : '', $user) === false) continue;
        if ($ip !== '' && stripos(isset($d['ip']) ? (string)$d['ip'] : '', $ip) === false) continue;
        if ($action !== '' && stripos(isset($d['action']) ? (string)$d['action'] : '', $action) === false) continue;
        if ($q !== '') {
            $hay = (isset($d['detail']) ? (string)$d['detail'] : '') . ' ' . (isset($d['action']) ? (string)$d['action'] : '');
            if (stripos($hay, $q) === false) continue;
        }
        $t = isset($d['t']) ? (string)$d['t'] : '';
        if ($from !== '' && $t < $from) continue;
        if ($to !== '' && $t > ($to . (strlen($to) <= 10 ? ' 23:59:59' : ''))) continue;
        $out[] = $d;
    }
    $total = count($out);
    return array($total, array_slice($out, max(0, (int)$offset), max(1, (int)$limit)));
}

/* ============================================================
 *  分享增强：访问统计 / 下载限制 / 密码尝试限速
 * ========================================================== */

function fm_share_update($token, $fn) {
    $list = fm_share_list();
    if (!isset($list[$token]) || !is_array($list[$token])) return false;
    $m = $list[$token];
    $fn($m);
    $list[$token] = $m;
    return fm_share_save($list);
}

function fm_share_record($token, $action, $detail = '') {
    $ip = fm_client_ip();
    fm_share_update($token, function (&$m) use ($action, $detail, $ip) {
        $now = time();
        if ($action === 'view') $m['views'] = (isset($m['views']) ? (int)$m['views'] : 0) + 1;
        if ($action === 'download') $m['downloads'] = (isset($m['downloads']) ? (int)$m['downloads'] : 0) + 1;
        $m['last_access'] = $now;
        if (!isset($m['logs']) || !is_array($m['logs'])) $m['logs'] = array();
        $m['logs'][] = array('t' => date('Y-m-d H:i:s'), 'ip' => $ip, 'action' => $action, 'detail' => $detail);
        if (count($m['logs']) > 20) $m['logs'] = array_slice($m['logs'], -20);
    });
}

function fm_share_pass_lock($token, $record = false) {
    $file = __DIR__ . '/.fm_share_lock.php';
    $now = time();
    $key = md5($token . '|' . fm_client_ip());
    $map = fm_login_lock_map($file);
    foreach ($map as $k => $v) {
        if (!is_array($v)) { unset($map[$k]); continue; }
        $ts = isset($v['ts']) ? (int)$v['ts'] : 0;
        $until = isset($v['until']) ? (int)$v['until'] : 0;
        if ($ts && $now - $ts > 86400 && $until < $now) unset($map[$k]);
    }
    $e = isset($map[$key]) && is_array($map[$key]) ? $map[$key] : array('fails' => 0, 'until' => 0, 'ts' => 0);
    $fails = (int)(isset($e['fails']) ? $e['fails'] : 0);
    $until = (int)(isset($e['until']) ? $e['until'] : 0);
    $ts = (int)(isset($e['ts']) ? $e['ts'] : 0);
    if ($until >= $now) return -1;
    if ($ts && $now - $ts > 600) $fails = 0;
    if (!$record) return $fails;
    $fails++;
    if ($fails >= 5) $until = $now + 300;
    $map[$key] = array('fails' => $fails, 'until' => $until, 'ts' => $now, 'ip' => fm_client_ip());
    @file_put_contents($file, FM_LOCK_HDR . "\n" . json_encode($map, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $fails;
}

function fm_share_pass_clear($token) {
    $file = __DIR__ . '/.fm_share_lock.php';
    $map = fm_login_lock_map($file);
    unset($map[md5($token . '|' . fm_client_ip())]);
    if (count($map)) @file_put_contents($file, FM_LOCK_HDR . "\n" . json_encode($map, JSON_UNESCAPED_UNICODE), LOCK_EX);
    else @unlink($file);
}

/* ============================================================
 *  配置导入 / 导出（仅非敏感设置）
 * ========================================================== */

function fm_exportable_config() {
    $cfg = fm_config();
    if (!is_array($cfg)) return array();
    $out = array('version' => 1, 'exported_at' => date('Y-m-d H:i:s'));
    $keys = array('user', 'guest', 'upblack', 'hide', 'idle', 'root', 'textexts', 'logretention');
    foreach ($keys as $k) {
        if (isset($cfg[$k])) $out[$k] = $cfg[$k];
    }
    return $out;
}

function fm_handle_importconfig() {
    $raw = isset($_POST['data']) ? (string)$_POST['data'] : '';
    $data = json_decode($raw, true);
    if (!is_array($data)) { fm_flash('配置格式无效：不是有效的 JSON', 'err'); fm_redirect(fm_self() . '?backup=1'); }
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();
    $applied = array();
    if (isset($data['user'])) {
        $u = fm_safe_username((string)$data['user']);
        if ($u !== '' && $u !== fm_current_user()) { $cfg['user'] = $u; $_SESSION['fm_user'] = $u; $applied[] = '用户名'; }
    }
    foreach (array('upblack', 'textexts') as $k) {
        if (isset($data[$k]) && is_string($data[$k]) && strlen($data[$k]) < 2000) { $cfg[$k] = trim($data[$k]); $applied[] = $k; }
    }
    if (isset($data['hide']) && is_array($data['hide'])) {
        $hide = array();
        foreach ($data['hide'] as $h) {
            $h = fm_safe_filename((string)$h);
            if ($h !== '') $hide[] = $h;
        }
        $cfg['hide'] = array_values(array_unique($hide));
        $applied[] = '文件屏蔽';
    }
    if (isset($data['guest'])) { $cfg['guest'] = (int)$data['guest'] ? 1 : 0; $applied[] = '访问设置'; }
    if (isset($data['idle']) && is_numeric($data['idle'])) { $cfg['idle'] = max(0, min(2592000, (int)$data['idle'])); $applied[] = '闲置登出'; }
    if (isset($data['root']) && is_string($data['root'])) {
        $r = trim($data['root']);
        if ($r === '' || is_dir($r)) { if ($r === '') unset($cfg['root']); else $cfg['root'] = $r; $applied[] = '根目录'; }
    }
    if (isset($data['logretention']) && is_numeric($data['logretention'])) { $cfg['logretention'] = max(0, min(3650, (int)$data['logretention'])); $applied[] = '日志保留'; }
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(fm_self() . '?backup=1'); }
    fm_log('导入配置', '应用项：' . ($applied ? implode('、', $applied) : '无'));
    fm_flash('配置导入成功' . ($applied ? '（' . implode('、', $applied) . '）' : ''));
    fm_redirect(fm_self() . '?backup=1');
}

/* ============================================================
 *  文件属性
 * ========================================================== */

function fm_mode_rwx($mode) {
    $m = $mode & 0777;
    $s = '';
    for ($i = 8; $i >= 0; $i--) {
        $bit = 1 << $i;
        if ($i % 3 === 2) $s .= ($m & $bit) ? 'r' : '-';
        elseif ($i % 3 === 1) $s .= ($m & $bit) ? 'w' : '-';
        else $s .= ($m & $bit) ? 'x' : '-';
    }
    return $s;
}

function fm_dir_stats($dir) {
    $files = 0; $dirs = 0; $size = 0;
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            if ($f->isDir()) $dirs++;
            else { $files++; $size += (int)$f->getSize(); }
        }
    } catch (Throwable $e) {}
    return array('files' => $files, 'dirs' => $dirs, 'size' => $size);
}

function fm_handle_fileinfo() {
    $rel = isset($_POST['path']) ? fm_sanitize(str_replace('\\', '/', (string)$_POST['path'])) : '';
    if ($rel === '') fm_json_response(false, '无效的路径');
    $abs = fm_abs($rel);
    if ($abs === '' || (!file_exists($abs) && !is_link($abs))) fm_json_response(false, '文件不存在');
    $st = @lstat($abs);
    if (!is_array($st)) fm_json_response(false, '无法读取属性');
    clearstatcache(true, $abs);
    $name = basename($abs);
    $isDir = is_dir($abs);
    $isLink = is_link($abs);
    $ext = $isDir ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $info = array(
        'name' => $name,
        'rel' => $rel,
        'abs' => $abs,
        'dir' => fm_dirname_rel($rel),
        'is_dir' => $isDir,
        'is_link' => $isLink,
        'link_target' => $isLink ? (string)@readlink($abs) : '',
        'ext' => $ext,
        'type' => fm_type_label($isDir, $name),
        'mime' => '',
        'size' => $isDir ? 0 : (int)$st['size'],
        'items' => 0,
        'files' => 0,
        'dirs' => 0,
        'mtime' => date('Y-m-d H:i:s', (int)$st['mtime']),
        'atime' => date('Y-m-d H:i:s', (int)$st['atime']),
        'ctime' => date('Y-m-d H:i:s', (int)$st['ctime']),
        'mode' => substr(sprintf('%o', (int)$st['mode']), -4),
        'rwx' => fm_mode_rwx((int)$st['mode']),
        'uid' => (int)$st['uid'],
        'gid' => (int)$st['gid'],
        'owner' => '',
        'group' => '',
        'readable' => is_readable($abs),
        'writable' => is_writable($abs),
    );
    if (function_exists('posix_getpwuid')) { $u = @posix_getpwuid((int)$st['uid']); if (is_array($u) && isset($u['name'])) $info['owner'] = (string)$u['name']; }
    if (function_exists('posix_getgrgid')) { $g = @posix_getgrgid((int)$st['gid']); if (is_array($g) && isset($g['name'])) $info['group'] = (string)$g['name']; }
    if ($info['owner'] === '') $info['owner'] = (string)$info['uid'];
    if ($info['group'] === '') $info['group'] = (string)$info['gid'];
    if ($isDir) {
        $ds = fm_dir_stats($abs);
        $info['items'] = $ds['files'] + $ds['dirs'];
        $info['files'] = $ds['files'];
        $info['dirs'] = $ds['dirs'];
        $info['size'] = $ds['size'];
        $info['mime'] = '文件夹';
    } elseif (!$isLink) {
        if (function_exists('finfo_open')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) { $m = @finfo_file($fi, $abs); if (is_string($m)) $info['mime'] = $m; @finfo_close($fi); }
        }
        if ($info['mime'] === '' && function_exists('mime_content_type')) { $m = @mime_content_type($abs); if (is_string($m)) $info['mime'] = $m; }
        if ($info['mime'] === '' || $info['mime'] === 'application/octet-stream') {
            $mimeMap = array(
                'txt' => 'text/plain', 'md' => 'text/markdown', 'markdown' => 'text/markdown',
                'html' => 'text/html', 'htm' => 'text/html', 'css' => 'text/css',
                'js' => 'application/javascript', 'mjs' => 'application/javascript',
                'json' => 'application/json', 'xml' => 'application/xml', 'svg' => 'image/svg+xml',
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
                'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
                'pdf' => 'application/pdf', 'zip' => 'application/zip', 'rar' => 'application/vnd.rar',
                '7z' => 'application/x-7z-compressed', 'gz' => 'application/gzip', 'tar' => 'application/x-tar',
                'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'mp4' => 'video/mp4', 'mkv' => 'video/x-matroska',
                'exe' => 'application/x-msdownload', 'msi' => 'application/x-msi',
                'php' => 'text/x-php', 'py' => 'text/x-python', 'sh' => 'text/x-shellscript',
                'csv' => 'text/csv', 'sql' => 'application/sql',
            );
            if (isset($mimeMap[$ext])) $info['mime'] = $mimeMap[$ext];
            elseif ($info['mime'] === '') $info['mime'] = 'application/octet-stream';
        }
        if (function_exists('getimagesize') && fm_is_image($name)) {
            $im = @getimagesize($abs);
            if (is_array($im) && !empty($im[0]) && !empty($im[1])) {
                $info['image_w'] = (int)$im[0];
                $info['image_h'] = (int)$im[1];
            }
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => true, 'info' => $info), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fm_handle_filehash() {
    @set_time_limit(300);
    $rel = isset($_POST['path']) ? fm_sanitize(str_replace('\\', '/', (string)$_POST['path'])) : '';
    if ($rel === '') fm_json_response(false, '无效的路径');
    $abs = fm_abs($rel);
    if ($abs === '' || !is_file($abs)) fm_json_response(false, '文件不存在');
    $h = @hash_file('sha256', $abs);
    if ($h === false) fm_json_response(false, '计算失败');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => true, 'hash' => $h), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ============================================================
 *  分享链接
 * ========================================================== */

function fm_share_list() {
    $cfg = fm_config();
    return (!empty($cfg['shares']) && is_array($cfg['shares'])) ? $cfg['shares'] : array();
}

function fm_share_save($list) {
    $cfg = fm_config();
    if ($cfg === null) return false;
    if (count($list)) $cfg['shares'] = $list;
    else unset($cfg['shares']);
    return fm_save_config($cfg);
}

function fm_share_valid_token($t) {
    return is_string($t) && preg_match('/^[a-f0-9]{32}$/', $t) === 1;
}

/** 分享有效期时长（秒，0=永久）：新格式 ttl，旧格式由 expires-created 换算 */
function fm_share_ttl($m) {
    if (isset($m['ttl'])) return max(0, (int)$m['ttl']);
    if (!empty($m['expires']) && (int)$m['expires'] > 0) {
        $c = isset($m['created']) ? (int)$m['created'] : 0;
        return $c > 0 ? max(0, (int)$m['expires'] - $c) : 0;
    }
    return 0;
}

function fm_share_duration_label($sec) {
    $sec = (int)$sec;
    if ($sec <= 0) return '永久';
    if ($sec < 60) return $sec . ' 秒';
    if ($sec < 3600) {
        $m = intdiv($sec, 60); $s = $sec % 60;
        return $m . ' 分钟' . ($s ? ' ' . $s . ' 秒' : '');
    }
    if ($sec < 86400) {
        $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60);
        return $h . ' 小时' . ($m ? ' ' . $m . ' 分钟' : '');
    }
    $d = intdiv($sec, 86400); $h = intdiv($sec % 86400, 3600);
    return $d . ' 天' . ($h ? ' ' . $h . ' 小时' : '');
}

function fm_share_expire_label($m) {
    if (!is_array($m)) {
        $e = (int)$m;
        if ($e <= 0) return '永久';
        return date('Y-m-d H:i', $e) . (time() > $e ? '（已过期）' : '');
    }
    $ttl = fm_share_ttl($m);
    if ($ttl <= 0) return '永久';
    $first = isset($m['first_access']) ? (int)$m['first_access'] : 0;
    if ($first <= 0) return '首次访问起 ' . fm_share_duration_label($ttl);
    $exp = $first + $ttl;
    return date('Y-m-d H:i', $exp) . (time() > $exp ? '（已过期）' : '');
}

/**
 * 读取分享。有效期从首次访问开始计算：$touch=true 时若尚未开始计时则记录 first_access。
 * 已过期返回 null。
 */
function fm_share_get($token, $touch = false) {
    if (!fm_share_valid_token($token)) return null;
    $list = fm_share_list();
    if (!isset($list[$token]) || !is_array($list[$token])) return null;
    $m = $list[$token];
    $ttl = fm_share_ttl($m);
    $first = isset($m['first_access']) ? (int)$m['first_access'] : 0;
    if ($ttl > 0 && $first > 0 && time() > $first + $ttl) return null;
    if ($touch && $ttl > 0 && $first <= 0) {
        $m['ttl'] = $ttl;
        $m['first_access'] = time();
        unset($m['expires']);
        $list[$token] = $m;
        if (!fm_share_save($list)) return null;
    }
    return $m;
}

function fm_share_prune() {
    $list = fm_share_list();
    $now = time();
    $dirty = false;
    foreach ($list as $t => $m) {
        $ttl = is_array($m) ? fm_share_ttl($m) : 0;
        $first = (is_array($m) && isset($m['first_access'])) ? (int)$m['first_access'] : 0;
        if ($ttl > 0 && $first > 0 && $now > $first + $ttl) { unset($list[$t]); $dirty = true; }
    }
    if ($dirty) fm_share_save($list);
}

function fm_share_url($token) { return fm_self() . '?share=' . $token; }

function fm_share_abs_url($token) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . fm_share_url($token);
}

function fm_handle_totpstart() {
    $cfg = fm_config();
    if ($cfg === null || fm_totp_enabled()) fm_redirect();
    fm_totp_trust_clear();
    $cfg['totp_secret'] = fm_totp_new_secret();
    $cfg['totp_enabled'] = 0;
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(); }
    fm_log('两步验证', '生成密钥，等待验证启用');
    fm_redirect(fm_self() . '?totp_setup=1');
}

function fm_handle_totpconfirm() {
    $cfg = fm_config();
    if ($cfg === null || empty($cfg['totp_secret'])) fm_redirect();
    $code = isset($_POST['code']) ? (string)$_POST['code'] : '';
    if (!fm_totp_verify($cfg['totp_secret'], $code)) {
        fm_flash('验证码不正确，请检查手机时间后重试', 'err');
        fm_redirect(fm_self() . '?totp_setup=1');
    }
    $cfg['totp_enabled'] = 1;
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(); }
    $trustTtl = fm_totp_trust_ttl();
    if ($trustTtl > 0) fm_totp_trust_set($trustTtl);
    fm_log('两步验证', '已启用');
    fm_flash($trustTtl > 0
        ? '两步验证已启用，当前浏览器已信任 ' . fm_format_duration($trustTtl)
        : '两步验证已启用，下次登录需要输入动态验证码');
    fm_redirect();
}

function fm_handle_totpdisable() {
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();
    $cur = isset($_POST['curpass']) ? (string)$_POST['curpass'] : '';
    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect(fm_self() . '?totp_setup=1');
    }
    unset($cfg['totp_secret'], $cfg['totp_enabled']);
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(); }
    fm_totp_trust_clear();
    fm_log('两步验证', '已关闭');
    fm_flash('两步验证已关闭');
    fm_redirect();
}

function fm_handle_totpcancel() {
    $cfg = fm_config();
    if ($cfg === null || fm_totp_enabled()) fm_redirect();
    unset($cfg['totp_secret'], $cfg['totp_enabled']);
    fm_save_config($cfg);
    fm_totp_trust_clear();
    fm_redirect();
}

function fm_handle_totptrust() {
    $cfg = fm_config();
    if ($cfg === null || !fm_totp_enabled()) { fm_flash('请先启用两步验证', 'err'); fm_redirect(fm_self() . '?totp_setup=1'); }
    $val  = trim(isset($_POST['trustnum']) ? (string)$_POST['trustnum'] : '');
    $unit = isset($_POST['trustunit']) ? (string)$_POST['trustunit'] : 'd';
    if (!preg_match('/^\d{1,6}$/', $val)) { fm_flash('信任时长需为非负整数', 'err'); fm_redirect(fm_self() . '?totp_setup=1'); }
    $unitSec = array('m' => 60, 'h' => 3600, 'd' => 86400);
    if (!isset($unitSec[$unit])) $unit = 'd';
    $sec = (int)$val * $unitSec[$unit];
    if ($sec > FM_TOTP_TRUST_MAX) { fm_flash('信任时长不能超过 365 天', 'err'); fm_redirect(fm_self() . '?totp_setup=1'); }
    $cfg['totp_trust'] = $sec;
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(fm_self() . '?totp_setup=1'); }
    if ($sec > 0) {
        fm_totp_trust_set($sec);
        $msg = '信任时长已设为 ' . $val . ($unit === 'd' ? ' 天' : ($unit === 'h' ? ' 小时' : ' 分钟')) . '，当前浏览器已受信任';
    } else {
        fm_totp_trust_clear();
        $msg = '已关闭信任设备，每次登录都需要验证动态验证码';
    }
    fm_log('两步验证', $msg);
    fm_flash($msg);
    fm_redirect(fm_self() . '?totp_setup=1');
}

function fm_handle_setlogretention() {
    $days = isset($_POST['days']) ? (int)$_POST['days'] : 30;
    $days = max(0, min(3650, $days));
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();
    $cfg['logretention'] = $days;
    if (!fm_save_config($cfg)) { fm_flash('保存配置失败', 'err'); fm_redirect(fm_self() . '?logs=1'); }
    fm_log('日志设置', '保留天数：' . ($days > 0 ? $days . ' 天' : '永久'));
    fm_flash('日志保留策略已更新（' . ($days > 0 ? $days . ' 天' : '永久') . '）');
    fm_redirect(fm_self() . '?logs=1');
}

function fm_handle_batchcopy() {
    $dir   = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $to    = fm_sanitize(str_replace('\\', '/', isset($_POST['target']) ? (string)$_POST['target'] : ''));
    $tAbs  = fm_abs($to);
    if (!is_dir($tAbs)) { fm_flash('目标文件夹不存在', 'err'); fm_redirect(fm_back($dir)); }
    $ok = 0; $fail = 0;
    foreach ($paths as $p) {
        $rel = fm_sanitize((string)$p);
        if ($rel === '') continue;
        $abs = fm_abs($rel);
        if ($abs === '' || !file_exists($abs) || fm_is_core(basename($abs))) { $fail++; continue; }
        if ($to === $rel || strpos($to . '/', $rel . '/') === 0) { $fail++; continue; }
        $dest = $tAbs . '/' . basename($abs);
        if (file_exists($dest)) $dest = fm_unique_path($dest);
        if (fm_copy_path($abs, $dest)) { $ok++; fm_log('批量复制', $rel . ' → ' . $to); } else $fail++;
    }
    fm_log('批量复制', '成功 ' . $ok . ' 个，失败 ' . $fail . ' 个');
    fm_flash('批量复制完成：成功 ' . $ok . ' 个，失败 ' . $fail . ' 个', $fail ? 'warn' : 'ok');
    fm_redirect(fm_back($to));
}

function fm_handle_sharecreate() {
    $rel = isset($_POST['path']) ? fm_sanitize(str_replace('\\', '/', (string)$_POST['path'])) : '';
    if ($rel === '') fm_json_response(false, '无效的路径');
    $abs = fm_abs($rel);
    if ($abs === '' || !file_exists($abs)) fm_json_response(false, '文件或文件夹不存在');
    if (FM_HIDE_CORE && fm_is_core(basename($abs))) fm_json_response(false, '核心文件不允许分享');
    if (in_array('.trash', explode('/', $rel), true)) fm_json_response(false, '回收站不允许分享');
    $expire = isset($_POST['expire']) ? (int)$_POST['expire'] : 0;
    if ($expire === 0) {
        $expire = 0;
    } elseif ($expire < 0) {
        fm_json_response(false, '有效期无效');
    } elseif ($expire < 60) {
        fm_json_response(false, '有效期最短为 1 分钟');
    } elseif ($expire > 315360000) {
        fm_json_response(false, '有效期不能超过 10 年');
    }
    $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
    if ($pass !== '' && strlen($pass) < 4) fm_json_response(false, '访问密码至少 4 位');
    if (strlen($pass) > 64) fm_json_response(false, '访问密码过长');
    $note = isset($_POST['note']) ? trim((string)$_POST['note']) : '';
    if (function_exists('mb_substr')) $note = mb_substr($note, 0, 200, 'UTF-8'); else $note = substr($note, 0, 200);
    $maxDl = isset($_POST['max_downloads']) ? (int)$_POST['max_downloads'] : 0;
    if ($maxDl < 0) $maxDl = 0;
    if ($maxDl > 1000000) $maxDl = 1000000;
    $list = fm_share_list();
    fm_share_prune();
    $list = fm_share_list();
    do { $token = bin2hex(random_bytes(16)); } while (isset($list[$token]));
    $list[$token] = array(
        'path' => $rel,
        'name' => basename($abs),
        'kind' => is_dir($abs) ? 'dir' : 'file',
        'created' => time(),
        'ttl' => $expire,
        'first_access' => 0,
        'pass' => $pass !== '' ? password_hash($pass, PASSWORD_DEFAULT) : '',
        'note' => $note,
        'max_downloads' => $maxDl,
        'views' => 0,
        'downloads' => 0,
        'last_access' => 0,
        'logs' => array(),
        'created_by' => fm_current_user(),
    );
    if (!fm_share_save($list)) fm_json_response(false, '保存分享配置失败');
    fm_log('创建分享', $rel . '（' . ($expire > 0 ? fm_share_duration_label($expire) . '（自首次访问起）' : '永久') . ($pass !== '' ? '，有密码' : '') . '）');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => true, 'token' => $token, 'url' => fm_share_abs_url($token)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fm_handle_delshare() {
    $token = isset($_POST['token']) ? (string)$_POST['token'] : '';
    $list = fm_share_list();
    if (fm_share_valid_token($token) && isset($list[$token])) {
        $name = isset($list[$token]['name']) ? $list[$token]['name'] : '';
        unset($list[$token]);
        fm_share_save($list);
        fm_log('取消分享', $name);
        fm_flash('分享链接已取消');
    } else {
        fm_flash('分享不存在', 'err');
    }
    fm_redirect(fm_self() . '?shares=1');
}

function fm_handle_delsharebatch() {
    $tokens = (isset($_POST['tokens']) && is_array($_POST['tokens'])) ? $_POST['tokens'] : array();
    $list = fm_share_list();
    $n = 0;
    foreach ($tokens as $t) {
        if (fm_share_valid_token($t) && isset($list[$t])) { unset($list[$t]); $n++; }
    }
    if ($n > 0) { fm_share_save($list); fm_log('批量取消分享', '共 ' . $n . ' 个'); fm_flash('已取消 ' . $n . ' 个分享链接'); }
    else fm_flash('未选择分享链接', 'warn');
    fm_redirect(fm_self() . '?shares=1');
}

function fm_handle_sharepass() {
    fm_verify_csrf();
    $token = isset($_POST['share']) ? (string)$_POST['share'] : '';
    $pass = isset($_POST['share_pass']) ? (string)$_POST['share_pass'] : '';
    $m = fm_share_get($token, true);
    if ($m === null) { fm_flash('分享不存在或已过期', 'err'); fm_redirect(fm_self()); }
    if (fm_share_pass_lock($token, false) === -1) {
        fm_flash('密码尝试次数过多，请 5 分钟后再试', 'err');
        fm_redirect(fm_share_url($token));
    }
    if (empty($m['pass']) || password_verify($pass, (string)$m['pass'])) {
        fm_share_pass_clear($token);
        if (empty($_SESSION['fm_share_ok']) || !is_array($_SESSION['fm_share_ok'])) $_SESSION['fm_share_ok'] = array();
        $_SESSION['fm_share_ok'][$token] = time();
        fm_log('访问分享', (isset($m['name']) ? (string)$m['name'] : '') . ($pass !== '' ? '（密码正确）' : ''));
        fm_share_record($token, 'unlock', '密码正确');
        fm_redirect(fm_share_url($token));
    }
    $fails = fm_share_pass_lock($token, true);
    usleep(200000);
    fm_log('分享密码错误', (isset($m['name']) ? (string)$m['name'] : '') . '（连续失败[' . (int)$fails . ']次）');
    fm_share_record($token, 'badpass', '密码错误（连续失败[' . (int)$fails . ']次）');
    fm_flash('访问密码不正确', 'err');
    fm_redirect(fm_share_url($token));
}

function fm_share_message($title, $msg) {
    fm_page_head($title, null, 'auth-body');
    echo '<div class="auth-wrap"><div class="card"><h1>' . fm_e($title) . '</h1><p class="sub">' . $msg . '</p></div></div>';
    fm_page_foot();
}

function fm_serve_share($token) {
    $m = fm_share_get($token, true);
    if ($m === null) { fm_share_message('分享不可用', '链接不存在或已过期'); return; }
    $sharePath = isset($m['path']) ? fm_sanitize((string)$m['path']) : '';
    $absPath = $sharePath !== '' ? fm_abs($sharePath) : '';
    if ($absPath === '' || !file_exists($absPath)) { fm_share_message('分享不可用', '分享的文件已不存在'); return; }
    $needPass = !empty($m['pass']);
    $unlocked = !empty($_SESSION['fm_share_ok'][$token]);
    if ($needPass && !$unlocked) {
        fm_page_head('分享访问', null, 'auth-body');
        ?>
<div class="auth-wrap"><div class="card">
  <h1>🔗 需要访问密码</h1>
  <p class="sub"><?= fm_e(isset($m['name']) ? (string)$m['name'] : '') ?></p>
  <form method="post" action="<?= fm_e(fm_self()) ?>">
    <input type="hidden" name="action" value="sharepass">
    <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    <input type="hidden" name="share" value="<?= fm_e($token) ?>">
    <label for="sp">访问密码</label>
    <input id="sp" type="password" name="share_pass" required autocomplete="off" autofocus>
    <button class="btn primary" type="submit">验证并访问</button>
  </form>
</div></div>
<?php
        fm_page_foot();
        return;
    }

    /* 单文件分享 */
    if (empty($m['kind']) || $m['kind'] === 'file' || is_file($absPath)) {
        /* 内联预览输出（图片 / PDF / 音视频 / SVG） */
        if (isset($_GET['inline']) && is_file($absPath)) {
            $iext = fm_ext($absPath);
            $imap = array(
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
                'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'avif' => 'image/avif',
                'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
                'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
                'mp4' => 'video/mp4', 'webm' => 'video/webm',
            );
            if (!isset($imap[$iext])) { http_response_code(415); echo 'Not previewable'; exit; }
            header('Content-Type: ' . $imap[$iext]);
            header('X-Content-Type-Options: nosniff');
            header("Content-Disposition: inline; filename=\"preview\"; filename*=UTF-8''" . rawurlencode(basename($absPath)));
            header('Cache-Control: private, no-store');
            if ($iext === 'svg') header('Content-Security-Policy: sandbox');
            header('Content-Length: ' . filesize($absPath));
            readfile($absPath);
            exit;
        }
        if (isset($_GET['dl'])) {
            if (!is_file($absPath)) { fm_share_message('分享不可用', '文件不存在'); return; }
            $maxDl = isset($m['max_downloads']) ? (int)$m['max_downloads'] : 0;
            $curDl = isset($m['downloads']) ? (int)$m['downloads'] : 0;
            if ($maxDl > 0 && $curDl >= $maxDl) { fm_share_message('下载次数已达上限', '该分享链接的下载次数已用完'); return; }
            fm_share_record($token, 'download', '下载文件');
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('X-Content-Type-Options: nosniff');
            header("Content-Disposition: attachment; filename=\"download\"; filename*=UTF-8''" . rawurlencode(basename($absPath)));
            header('Content-Length: ' . filesize($absPath));
            header('Cache-Control: no-store');
            readfile($absPath);
            exit;
        }
        fm_log('访问分享', (isset($m['name']) ? (string)$m['name'] : ''));
        fm_share_record($token, 'view', '查看分享页');
        $sname = isset($m['name']) ? (string)$m['name'] : basename($absPath);
        $sext = fm_ext($absPath);
        $ssize = (int)@filesize($absPath);
        $sprev = '';
        $imgExts = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico', 'avif', 'svg');
        if (in_array($sext, $imgExts, true)) {
            $sprev = '<div class="share-preview"><img src="?share=' . fm_e($token) . '&inline=1" alt="' . fm_e($sname) . '"></div>';
        } elseif ($sext === 'pdf') {
            $sprev = '<div class="share-preview"><iframe src="?share=' . fm_e($token) . '&inline=1" title="PDF 预览"></iframe></div>';
        } elseif (in_array($sext, array('mp3', 'wav', 'ogg'), true)) {
            $sprev = '<div class="share-preview"><audio controls preload="metadata" src="?share=' . fm_e($token) . '&inline=1"></audio></div>';
        } elseif (in_array($sext, array('mp4', 'webm'), true)) {
            $sprev = '<div class="share-preview"><video controls preload="metadata" src="?share=' . fm_e($token) . '&inline=1"></video></div>';
        } elseif (in_array($sext, array_filter(explode(',', fm_text_exts())), true) && $ssize > 0 && $ssize <= 2 * 1024 * 1024) {
            $sc = @file_get_contents($absPath);
            if ($sc !== false && strpos($sc, "\0") === false) {
                if (function_exists('mb_check_encoding') && function_exists('mb_convert_encoding') && !mb_check_encoding($sc, 'UTF-8')) {
                    $conv = @mb_convert_encoding($sc, 'UTF-8', 'GB18030');
                    if ($conv !== false && mb_check_encoding($conv, 'UTF-8')) $sc = $conv;
                }
                $sprev = '<div class="share-preview"><pre class="share-preview-text">' . htmlspecialchars($sc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre></div>';
            }
        }
        fm_page_head('文件分享', null, 'auth-body');
        ?>
<div class="auth-wrap"><div class="card" style="max-width:<?= $sprev !== '' ? '760px' : '400px' ?>">
  <h1>🔗 文件分享</h1>
  <p class="sub"><?= fm_e($sname) ?></p>
  <div class="mut" style="text-align:center;font-size:13px;margin-bottom:6px">大小：<?= fm_e(fm_size(fm_path_size($absPath))) ?> · 有效期：<?= fm_e(fm_share_expire_label($m)) ?></div>
  <?= $sprev ?>
  <a class="btn primary" href="?share=<?= fm_e($token) ?>&amp;dl=1">⬇ 下载文件</a>
</div></div>
<?php
        fm_page_foot();
        return;
    }

    /* 文件夹分享：列表浏览 + 文件下载 */
    $sub = isset($_GET['dir']) ? fm_sanitize(str_replace('\\', '/', (string)$_GET['dir'])) : '';
    $fullRel = $sharePath . ($sub !== '' ? '/' . $sub : '');
    if ($sub !== '' && strpos($fullRel . '/', $sharePath . '/') !== 0) { fm_share_message('分享不可用', '路径无效'); return; }
    $curAbs = fm_abs($fullRel);
    if ($curAbs === '' || !is_dir($curAbs)) { fm_share_message('分享不可用', '目录不存在'); return; }

    if (isset($_GET['dl'])) {
        $d = fm_sanitize(str_replace('\\', '/', (string)$_GET['dl']));
        $dlRel = $d !== '' ? $sharePath . '/' . $d : '';
        if ($d === '' || strpos($dlRel, $sharePath . '/') !== 0) { fm_share_message('分享不可用', '路径无效'); return; }
        $dlAbs = fm_abs($dlRel);
        if ($dlAbs === '' || !is_file($dlAbs)) { fm_share_message('分享不可用', '文件不存在'); return; }
        $maxDl = isset($m['max_downloads']) ? (int)$m['max_downloads'] : 0;
        $curDl = isset($m['downloads']) ? (int)$m['downloads'] : 0;
        if ($maxDl > 0 && $curDl >= $maxDl) { fm_share_message('下载次数已达上限', '该分享链接的下载次数已用完'); return; }
        fm_log('下载分享文件', $dlRel);
        fm_share_record($token, 'download', $dlRel);
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: attachment; filename=\"download\"; filename*=UTF-8''" . rawurlencode(basename($dlAbs)));
        header('Content-Length: ' . filesize($dlAbs));
        header('Cache-Control: no-store');
        readfile($dlAbs);
        exit;
    }

    fm_log('访问分享', (isset($m['name']) ? (string)$m['name'] : '') . ($sub !== '' ? '/' . $sub : ''));
    fm_share_record($token, 'view', '查看分享文件夹' . ($sub !== '' ? '/' . $sub : ''));
    $items = array();
    $names = @scandir($curAbs);
    if (is_array($names)) {
        foreach ($names as $n) {
            if ($n === '.' || $n === '..') continue;
            if ($n !== '' && $n[0] === '.') continue;
            if (FM_HIDE_CORE && fm_is_core($n)) continue;
            if (fm_hide_match($n)) continue;
            $p = $curAbs . '/' . $n;
            $r = $sub !== '' ? $sub . '/' . $n : $n;
            $items[] = array('name' => $n, 'rel' => $r, 'isdir' => is_dir($p), 'size' => is_file($p) ? (int)@filesize($p) : 0);
        }
    }
    usort($items, function ($a, $b) {
        if ($a['isdir'] !== $b['isdir']) return $a['isdir'] ? -1 : 1;
        return strnatcasecmp($a['name'], $b['name']);
    });
    fm_page_head('文件夹分享', null, 'auth-body');
    ?>
<div class="wrap" style="max-width:960px;margin:24px auto">
  <div class="card" style="max-width:none;margin-bottom:16px">
    <h1 style="text-align:left;font-size:18px">🔗 文件夹分享：<?= fm_e(isset($m['name']) ? (string)$m['name'] : '') ?></h1>
    <div class="mut" style="font-size:12.5px">当前位置：<?= fm_e($sharePath . ($sub !== '' ? '/' . $sub : '')) ?> · 有效期：<?= fm_e(fm_share_expire_label($m)) ?></div>
  </div>
  <div class="panel"><div class="table-wrap"><table>
    <thead><tr><th>名称</th><th>大小</th><th style="text-align:right">操作</th></tr></thead>
    <tbody>
<?php if (empty($items)): ?>
      <tr><td colspan="3"><div class="empty">此目录为空</div></td></tr>
<?php else: foreach ($items as $it): ?>
      <tr>
        <td><?= $it['isdir'] ? '📁 <a href="?share=' . fm_e($token) . '&amp;dir=' . urlencode($it['rel']) . '">' . fm_e($it['name']) . '</a>' : '📄 ' . fm_e($it['name']) ?></td>
        <td class="mut"><?= $it['isdir'] ? '—' : fm_e(fm_size($it['size'])) ?></td>
        <td style="text-align:right"><?= $it['isdir'] ? '<a class="btn sm" href="?share=' . fm_e($token) . '&amp;dir=' . urlencode($it['rel']) . '">打开</a>' : '<a class="btn sm" href="?share=' . fm_e($token) . '&amp;dl=' . urlencode($it['rel']) . '">下载</a>' ?></td>
      </tr>
<?php endforeach; endif; ?>
    </tbody>
  </table></div></div>
</div>
<?php
    fm_page_foot();
}

function fm_handle_batchmove() {
    $dir   = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $to    = fm_sanitize(str_replace('\\', '/', isset($_POST['target']) ? (string)$_POST['target'] : ''));
    $tAbs  = fm_abs($to);
    if (!is_dir($tAbs)) { fm_flash('目标文件夹不存在：' . ($to === '' ? '根目录' : $to), 'err'); fm_redirect(fm_back($dir)); }
    $ok = 0; $fail = 0; $skip = 0;
    foreach ($paths as $p) {
        $rel = fm_sanitize((string)$p);
        if ($rel === '') continue;
        $abs = fm_abs($rel);
        if (fm_is_core(basename($abs))) { $fail++; continue; }
        if (fm_enc_is_locked_dir($rel)) { $fail++; continue; }   // 加密文件夹禁止移动（防绕过加密路径）
        if (!file_exists($abs)) continue;
        if (rtrim(dirname($abs), '/') === rtrim($tAbs, '/')) { $skip++; continue; }
        if (is_dir($abs) && strpos(rtrim($tAbs, '/') . '/', rtrim($abs, '/') . '/') === 0) { $skip++; continue; }
        $dest = $tAbs . '/' . basename($abs);
        if (file_exists($dest)) { $fail++; continue; }
        if (@rename($abs, $dest)) $ok++; else $fail++;
    }
    fm_log('批量移动', '→ ' . ($to === '' ? '根目录' : $to) . '，成功 ' . $ok . ' 个');
    fm_flash("批量移动完成：成功 {$ok} 个" . ($skip ? "，跳过 {$skip} 个" : '') . ($fail ? "，失败 {$fail} 个" : ''), $fail ? 'warn' : 'ok');
    fm_redirect(fm_back($dir));
}

function fm_handle_zipdl() {
    $dir   = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    if (!class_exists('ZipArchive')) { fm_flash('PHP 环境缺少 ZipArchive 扩展，无法打包', 'err'); fm_redirect(fm_back($dir)); }
    $tmp = tempnam(sys_get_temp_dir(), 'fmz');
    if ($tmp === false) { fm_flash('无法创建临时文件', 'err'); fm_redirect(fm_back($dir)); }
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); fm_flash('创建 ZIP 失败', 'err'); fm_redirect(fm_back($dir)); }
    $count = 0;
    foreach ($paths as $p) {
        $rel = fm_sanitize((string)$p);
        if ($rel === '') continue;
        $abs = fm_abs($rel);
        if (!file_exists($abs)) continue;
        fm_zip_add($zip, $abs, basename($abs), $count);
    }
    $zip->close();
    if ($count === 0) { @unlink($tmp); fm_flash('所选内容无法打包（读取失败）', 'err'); fm_redirect(fm_back($dir)); }
    fm_log('打包下载', $count . ' 项');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="files.zip"; filename*=UTF-8\'\'' . rawurlencode('files-' . date('Ymd-His') . '.zip'));
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

function fm_handle_compress() {
    $dir     = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $paths   = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $zipName = fm_safe_filename(isset($_POST['zipname']) ? (string)$_POST['zipname'] : '');
    $pwd     = isset($_POST['password']) ? trim((string)$_POST['password']) : '';
    if ($zipName === '') { fm_flash('压缩包名称不能为空', 'err'); fm_redirect(fm_back($dir)); }
    if (strtolower(fm_ext($zipName)) !== 'zip') $zipName .= '.zip';
    if (strlen($pwd) > 128) { fm_flash('密码过长（最多 128 字符）', 'err'); fm_redirect(fm_back($dir)); }
    if (!class_exists('ZipArchive')) { fm_flash('PHP 环境缺少 ZipArchive 扩展，无法压缩', 'err'); fm_redirect(fm_back($dir)); }

    $destDir = fm_abs($dir);
    if ($destDir === '') { fm_flash('目标目录无效', 'err'); fm_redirect(fm_back($dir)); }
    $result = fm_zip_create($paths, $destDir, $zipName, $pwd);
    if (!$result[0]) { fm_flash($result[1], 'err'); fm_redirect(fm_back($dir)); }
    $finalRel = fm_sanitize($dir === '' ? basename($result[1]['path']) : $dir . '/' . basename($result[1]['path']));
    fm_log('压缩' . ($pwd !== '' ? '（加密）' : ''), $finalRel . '（' . $result[1]['count'] . ' 项）');
    if ($pwd !== '' && !empty($result[1]['encFail'])) {
        fm_flash('压缩包已创建，但当前主机不支持加密压缩，实际为未加密包', 'warn');
    } else {
        fm_flash('压缩包 "' . basename($result[1]['path']) . '" 创建成功（' . $result[1]['count'] . ' 项）' . ($pwd !== '' ? '，已加密' : ''));
    }
    fm_redirect(fm_back($dir));
}

function fm_handle_extract() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $to  = fm_sanitize(str_replace('\\', '/', isset($_POST['target']) ? (string)$_POST['target'] : ''));
    if (strtolower(fm_ext($rel)) !== 'zip') { fm_flash('仅支持解压 .zip 压缩包', 'err'); fm_redirect(fm_back($dir)); }
    $abs = fm_abs($rel);
    if (!is_file($abs)) { fm_flash('压缩包不存在', 'err'); fm_redirect(fm_back($dir)); }
    if (!class_exists('ZipArchive')) { fm_flash('PHP 环境缺少 ZipArchive 扩展，无法解压', 'err'); fm_redirect(fm_back($dir)); }
    $tAbs = fm_abs($to);
    if (!is_dir($tAbs) && !@mkdir($tAbs, 0755, true)) { fm_flash('目标文件夹不存在且创建失败', 'err'); fm_redirect(fm_back($dir)); }

    $zip = new ZipArchive();
    if ($zip->open($abs) !== true) { fm_flash('打开压缩包失败（可能已损坏）', 'err'); fm_redirect(fm_back($dir)); }
    $pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if ($pwd !== '') $zip->setPassword($pwd);
    /* 解压预检：ZIP-Slip / 条数与体积上限 / 核心文件与写拦截名单 */
    if ($zip->numFiles > FM_EXTRACT_MAX_FILES) { $zip->close(); fm_flash('压缩包条目过多（上限 ' . FM_EXTRACT_MAX_FILES . '），已中止', 'err'); fm_redirect(fm_back($dir)); }
    $sumBytes = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if ($n === false) continue;
        $nn   = str_replace('\\', '/', $n);
        $segs = explode('/', $nn);
        $bad  = (strncmp($nn, '/', 1) === 0) || preg_match('/^[a-zA-Z]:/', $nn);
        foreach ($segs as $sg) { if ($sg === '..') $bad = true; }
        if ($bad) { $zip->close(); fm_flash('压缩包内包含不安全路径，已中止解压', 'err'); fm_redirect(fm_back($dir)); }
        $base = basename($nn);
        if ($base !== '' && (fm_is_core($base) || fm_write_blocked($base))) {
            $zip->close(); fm_flash('压缩包含受保护文件名（' . $base . '），已中止解压', 'err'); fm_redirect(fm_back($dir));
        }
        $st = $zip->statIndex($i);
        if (is_array($st)) $sumBytes += isset($st['size']) ? (int)$st['size'] : 0;
        if ($sumBytes > FM_EXTRACT_MAX_BYTES) { $zip->close(); fm_flash('压缩包解压后体积过大，已中止', 'err'); fm_redirect(fm_back($dir)); }
    }
    $num = $zip->numFiles;
    $ok = $zip->extractTo($tAbs);
    $zip->close();
    if (!$ok) {
        fm_flash($pwd === '' ? '解压失败：压缩包可能已加密，请重试并输入密码，或检查目录写权限' : '解压失败：密码可能不正确，或目录无写权限', 'err');
        fm_redirect(fm_back($dir));
    }
    fm_log('解压', $rel . ' → ' . ($to === '' ? '根目录' : $to) . '（' . $num . ' 项）');
    fm_flash('解压完成（' . $num . ' 项）→ ' . ($to === '' ? '根目录' : '"' . $to . '"'));
    fm_redirect(fm_back($dir));
}





function fm_handle_extractcheck() {
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $abs = fm_abs($rel);
    if (strtolower(fm_ext($abs)) !== 'zip' || !is_file($abs) || !class_exists('ZipArchive')) fm_json_response(false, '无法读取压缩包');
    $zip = new ZipArchive();
    if ($zip->open($abs) !== true) fm_json_response(false, '打开压缩包失败（可能已损坏）');
    /* 加密探测：尝试读取第一个文件条目，加密条目无密码时读取失败 */
    $enc = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if ($n === false || $n === '' || substr($n, -1) === '/') continue;
        $fp = $zip->getStream($n);
        if ($fp === false) { $enc = true; } else { fclose($fp); }
        break;
    }
    $zip->close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => true, 'encrypted' => $enc), JSON_UNESCAPED_UNICODE);
    exit;
}

function fm_handle_fetchassets() {
    @set_time_limit(300);
    $plan = fm_fetch_plan();
    $ok = 0; $skip = 0; $fail = 0; $failNames = array();
    foreach ($plan as $localRel => $urls) {
        $localAbs = __DIR__ . '/' . $localRel;
        if (is_file($localAbs)) { $skip++; continue; }   // 已存在，跳过
        $dir = dirname($localAbs);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $fail++; $failNames[] = basename($localRel); continue; }
        $done = false;
        foreach ($urls as $u) {
            $d = fm_fetch_url($u);
            if (is_string($d) && strlen($d) > 16 && substr(ltrim($d), 0, 1) !== '<') {   // 拒绝错误页
                if (@file_put_contents($localAbs, $d, LOCK_EX) !== false) { $done = true; break; }
            }
        }
        if ($done) $ok++; else { $fail++; $failNames[] = basename($localRel); }
    }
    fm_log('资源本地化', '成功 ' . $ok . '，跳过 ' . $skip . '，失败 ' . $fail);
    if ($fail) {
        fm_flash('资源本地化：成功 ' . $ok . '，跳过 ' . $skip . '，失败 ' . $fail . '（' . implode('、', array_slice($failNames, 0, 3)) . '）——可再次点击重试，若持续失败请检查主机外网请求权限', 'warn');
    } else {
        fm_flash('资源本地化完成：成功 ' . $ok . '，跳过 ' . $skip . '（已存在）。查看/编辑页已改用本地资源');
    }
    fm_redirect(fm_self());
}

function fm_handle_rename() {
    $dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $new = fm_safe_filename(isset($_POST['newname']) ? (string)$_POST['newname'] : '');
    if ($rel === '' || $new === '') { fm_flash('参数无效', 'err'); fm_redirect(fm_back($dir)); }
    $abs    = fm_abs($rel);
    $target = dirname($abs) . '/' . $new;
    if (fm_is_core(basename($abs)) || fm_is_core($new)) {
        fm_flash('系统文件受保护，禁止重命名', 'err');
        fm_redirect(fm_back($dir));
    }
    if (fm_write_blocked($new)) { fm_log('重命名被拦截', $rel . ' → ' . $new . '（命中黑名单/受保护名）'); fm_flash('新名称命中上传黑名单，禁止改为此类文件', 'err'); fm_redirect(fm_back($dir)); }
    if (fm_enc_is_locked_dir($rel)) { fm_log('重命名被拦截', $rel . '（文件夹已加密）'); fm_flash('该文件夹已加密，请先解除加密再重命名', 'err'); fm_redirect(fm_back($dir)); }
    if (!file_exists($abs)) {
        fm_flash('目标不存在', 'err');
    } elseif (file_exists($target)) {
        fm_flash('新名称已存在，请换一个', 'err');
    } elseif (!@rename($abs, $target)) {
        fm_flash('重命名失败，请检查权限', 'err');
    } else {
        fm_log('重命名', $rel . ' → ' . $new);
        fm_flash('已重命名为 "' . $new . '"');
    }
    fm_redirect(fm_back($dir));
}

function fm_handle_save() {
    $rel = fm_sanitize(isset($_POST['path']) ? (string)$_POST['path'] : '');
    $abs = fm_abs($rel);
    if ($rel === '' || !is_file($abs)) { fm_flash('文件不存在', 'err'); fm_redirect(); }
    if (!fm_is_core(basename($abs)) && fm_write_blocked(basename($abs))) { fm_flash('该文件受保护，禁止编辑保存', 'err'); fm_redirect(); }
    if (!fm_is_text($abs)) { fm_flash('只能编辑文本文件', 'err'); fm_redirect(fm_self() . '?view=' . urlencode($rel)); }

    $content = isset($_POST['content']) ? (string)$_POST['content'] : '';
    $enc = isset($_POST['encoding']) ? strtoupper(trim((string)$_POST['encoding'])) : 'UTF-8';
    if ($enc !== 'UTF-8' && $enc !== 'GBK' && $enc !== 'GB18030') $enc = 'UTF-8';
    $bytes = $content;
    if ($enc !== 'UTF-8' && function_exists('mb_convert_encoding')) {
        $conv = @mb_convert_encoding($content, 'GB18030', 'UTF-8');
        if ($conv !== false) $bytes = $conv;
    }
    if (strlen($bytes) > fm_max_text()) {
        fm_flash('内容超过大小限制（' . fm_size(fm_max_text()) . '）', 'err');
        fm_redirect(fm_self() . '?edit=' . urlencode($rel));
    }
    $r = @file_put_contents($abs, $bytes, LOCK_EX);
    if ($r === false) {
        fm_flash('保存失败，请检查文件写权限', 'err');
        fm_redirect(fm_self() . '?edit=' . urlencode($rel));   /* 失败留在编辑页，可改后重试 */
    }
    fm_log('保存文件', $rel . '（' . fm_size(strlen($bytes)) . '，' . $enc . '）');
    fm_flash('保存成功（' . fm_size(strlen($content)) . '）');
    fm_redirect(fm_self() . '?view=' . urlencode($rel));   /* 成功后跳查看页，不留在编辑页 */
}

function fm_handle_changepass() {
    $cur = isset($_POST['curpass'])  ? (string)$_POST['curpass']  : '';
    $p1  = isset($_POST['newpass'])  ? (string)$_POST['newpass']  : '';
    $p2  = isset($_POST['newpass2']) ? (string)$_POST['newpass2'] : '';
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();

    /* 必须先验证当前密码，防止会话被劫持后被人改密码 */
    if (!password_verify($cur, $cfg['hash'])) {
        usleep(100000);
        fm_flash('当前密码不正确', 'err');
        fm_redirect();
    }
    if (strlen($p1) < 6)  { fm_flash('新密码长度至少 6 位', 'err'); fm_redirect(); }
    if ($p1 !== $p2)      { fm_flash('两次输入的新密码不一致', 'err'); fm_redirect(); }
    if ($p1 === $cur)     { fm_flash('新密码不能与当前密码相同', 'err'); fm_redirect(); }

    $newCfg = $cfg;                               /* 保留其余全部配置（root/email/guest/maxtext/textexts 等） */
    $newCfg['user'] = fm_current_user();           /* 用户名保持不变 */
    $newCfg['hash'] = password_hash($p1, PASSWORD_DEFAULT);
    $newCfg['sesskey'] = bin2hex(random_bytes(16));   /* 使其它已登录会话立即失效 */
    if (!fm_save_config($newCfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect();
    }
    session_regenerate_id(true);   // 换密码后重置会话 ID，更安全
    fm_totp_trust_clear();         // 密码变更后旧的两步验证信任失效
    $_SESSION['fm_auth'] = true;   // 保持当前登录状态
    $_SESSION['fm_user'] = $newCfg['user'];
    $_SESSION['fm_skey'] = $newCfg['sesskey'];
    fm_log('修改密码', '');
    fm_flash('密码修改成功，下次登录请使用新密码');
    fm_redirect();
}

function fm_handle_changeuser() {
    $nu  = fm_safe_username(isset($_POST['username']) ? (string)$_POST['username'] : '');
    $oldUser = fm_current_user();
    $cfg = fm_config();
    if ($cfg === null) fm_redirect();

    if ($nu === '') { fm_flash('用户名需 2-32 个字符', 'err'); fm_redirect(); }
    if (hash_equals(fm_current_user(), $nu)) { fm_flash('用户名未修改', 'warn'); fm_redirect(); }

    $newCfg = $cfg;                               /* 保留其余全部配置 */
    $newCfg['user'] = $nu;                         /* 密码保持不变（hash 原样保留） */
    $newCfg['sesskey'] = bin2hex(random_bytes(16));   /* 使其它已登录会话立即失效 */
    if (!fm_save_config($newCfg)) {
        fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
        fm_redirect();
    }
    session_regenerate_id(true);
    fm_totp_trust_clear();         // 用户名变更会刷新 sesskey，同步清除旧信任
    $_SESSION['fm_auth'] = true;
    $_SESSION['fm_user'] = $nu;
    $_SESSION['fm_skey'] = $newCfg['sesskey'];
    fm_log('修改用户名', $oldUser . ' → ' . $nu);
    fm_flash('用户名已修改为 "' . $nu . '"');
    fm_redirect();
}

/* ============================================================
 *  页面渲染
 * ========================================================== */

function fm_page_head($title, $dir = null, $bodyClass = '') {
    if (!headers_sent()) {
    }
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f4f6fa">
<script src="<?= fm_e(fm_self()) ?>js/boot.js?v=<?= (int)@filemtime(__DIR__ . '/js/boot.js') ?>"></script>
<meta name="robots" content="noindex,nofollow">
<title><?= fm_e($title) ?> - <?= FM_TITLE ?></title>
<link rel="icon" type="image/svg+xml" href="<?= fm_e(fm_self()) ?>?favicon=1&amp;v=<?= fm_e(FM_BUILD) ?>">
<!-- FM build <?= FM_BUILD ?> -->
<link rel="stylesheet" href="<?= fm_e(fm_self()) ?>css/style.css?v=<?= (int)@filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body<?= $bodyClass ? ' class="' . fm_e($bodyClass) . '"' : '' ?>>
<?php if ($dir === null): ?>
<div class="auth-tools">
  <button class="btn" type="button" data-skin-opt="default" onclick="fmSetSkin('default')">默认</button>
  <button class="btn" type="button" data-skin-opt="minimal" onclick="fmSetSkin('minimal')">极简</button>
  <button class="btn" type="button" data-skin-opt="geometric" onclick="fmSetSkin('geometric')">几何</button>
  <button class="btn" type="button" id="fm-theme-btn" onclick="fmThemeToggle()" title="切换日/夜模式">🌙</button>
</div>
<?php endif; ?>
<?php $__idleT = fm_idle_timeout(); ?><script>var FM_DIR = <?= fm_js($dir) ?>; var FM_IDLE_TIMEOUT = <?= $__idleT ?>; var FM_IDLE_LEFT = <?= (fm_is_authed() && $__idleT > 0 && isset($_SESSION['fm_last'])) ? max(1, $__idleT - (time() - (int)$_SESSION['fm_last'])) : -1; ?>; var FM_CSRF = '<?= fm_csrf_token() ?>'; var FM_AUTHED = <?= fm_is_authed() ? 'true' : 'false' ?>;</script>
<?php if ($dir !== null): /* 登录后为管理顶栏，未登录为只读顶栏 */ ?>
<div class="topbar"><div class="topbar-in">
  <a class="logo" href="<?= fm_e(fm_self()) ?>" title="返回主页"><span class="dot"></span><?= FM_TITLE ?></a>
  <span class="spacer"></span>
  <?php if (fm_is_authed()): ?>
  <span class="mut" id="fm-idle-badge" style="display:none;font-size:12px;color:var(--warn)"></span>
  <div class="dropdown">
    <button class="btn" type="button" onclick="fmToggleDD(event)" style="font-size:15px" title="账号面板"><?= fm_e(fm_current_user()) ?></button>
    <div class="dd-menu" id="fm-user-menu">
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('user')">修改用户名</button>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('pass')">修改密码</button>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('totp')">两步验证</button>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('email')">邮箱绑定</button>
      <div class="dd-sep"></div>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('about')">关于</button>
      <div class="dd-sep"></div>
      <button class="dd-item" type="button" style="color:var(--err)" onclick="fmCloseDD();fmLogout()">退出登录</button>
    </div>
  </div>
  <div class="dropdown">
    <button class="btn primary tb" type="button" onclick="fmToggleDD(event)">文件操作</button>
    <div class="dd-menu" id="fm-actions-menu">
      <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenUpload()">上传文件</button>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmMkdir(FM_DIR)">新建文件夹</button>
      <button class="dd-item" type="button" onclick="fmCloseDD();fmNewFile(FM_DIR)">新建文件</button>
    </div>
  </div>
  <div class="dropdown">
    <button class="btn tb" type="button" onclick="fmToggleDD(event)">设置</button>
    <div class="dd-menu" id="fm-settings-menu">
      <div class="dd-sub" id="fm-theme-sub">
        <button class="dd-item dd-sub-btn" type="button" id="fm-theme-parent" onclick="fmToggleSub(event)" aria-haspopup="true" aria-expanded="false">主题<span class="dd-sub-cur" id="fm-skin-cur">默认</span><span class="dd-sub-arrow">◂</span></button>
        <div class="dd-menu dd-submenu" id="fm-theme-submenu">
          <button class="dd-item" type="button" data-skin-opt="default" onclick="fmCloseDD();fmSetSkin('default')">默认<span class="skin-check">✓</span></button>
          <button class="dd-item" type="button" data-skin-opt="minimal" onclick="fmCloseDD();fmSetSkin('minimal')">极简<span class="skin-check">✓</span></button>
          <button class="dd-item" type="button" data-skin-opt="geometric" onclick="fmCloseDD();fmSetSkin('geometric')">几何<span class="skin-check">✓</span></button>
          <div class="dd-sep"></div>
          <button class="dd-item" type="button" id="fm-theme-item" onclick="fmCloseDD();fmThemeToggle()">夜间模式</button>
        </div>
      </div>
      <div class="dd-sep"></div>
      <div class="dd-sub">
        <button class="dd-item dd-sub-btn" type="button" onclick="fmToggleSub(event)" aria-haspopup="true" aria-expanded="false">系统设置<span class="dd-sub-arrow">◂</span></button>
        <div class="dd-menu dd-submenu">
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('root')">根目录设置</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('edit')">查看与编辑</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('guest')">访问设置</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('hide')">文件屏蔽</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('enc')">文件夹加密</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmOpenSet('idle')">闲置登出</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?backup=1'">配置导入/导出</button>
<?php if (!is_file(__DIR__ . '/assets/cm/codemirror.min.js')): ?>
          <div class="dd-sep"></div>
          <button class="dd-item" type="button" onclick="fmCloseDD();fmFetchAssets()">资源本地化</button>
<?php endif; ?>
        </div>
      </div>
      <div class="dd-sub">
        <button class="dd-item dd-sub-btn" type="button" onclick="fmToggleSub(event)" aria-haspopup="true" aria-expanded="false">文件与分享<span class="dd-sub-arrow">◂</span></button>
        <div class="dd-menu dd-submenu">
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?trash=1'">回收站</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?shares=1'">分享管理</button>
        </div>
      </div>
      <div class="dd-sub">
        <button class="dd-item dd-sub-btn" type="button" onclick="fmToggleSub(event)" aria-haspopup="true" aria-expanded="false">日志与状态<span class="dd-sub-arrow">◂</span></button>
        <div class="dd-menu dd-submenu">
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?logs=1'">操作日志</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?info=1'">服务器信息</button>
          <button class="dd-item" type="button" onclick="fmCloseDD();window.location.href='?disk=1'">磁盘占用</button>
        </div>
      </div>
    </div>
  </div>
  <?php else: ?>
  <div class="dropdown">
    <button class="btn" type="button" id="fm-skin-btn" onclick="fmToggleDD(event)" title="切换主题"><span class="skin-ico">🎨</span><span id="fm-skin-label">默认</span></button>
    <div class="dd-menu" id="fm-skin-menu">
      <button class="dd-item" type="button" data-skin-opt="default" onclick="fmCloseDD();fmSetSkin('default')">默认<span class="skin-check">✓</span></button>
      <button class="dd-item" type="button" data-skin-opt="minimal" onclick="fmCloseDD();fmSetSkin('minimal')">极简<span class="skin-check">✓</span></button>
      <button class="dd-item" type="button" data-skin-opt="geometric" onclick="fmCloseDD();fmSetSkin('geometric')">几何<span class="skin-check">✓</span></button>
      <div class="dd-sep"></div>
      <button class="dd-item" type="button" id="fm-theme-item" onclick="fmCloseDD();fmThemeToggle()">夜间模式</button>
    </div>
  </div>
  <a class="btn primary tb" href="<?= fm_e(fm_self()) ?>?login=1">登录</a>
  <?php endif; ?>
</div></div>
<?php if (fm_is_authed()): ?>
<div class="modal-mask" id="fm-modal">
  <div class="modal">
    <div class="modal-head"><span>上传文件</span><button type="button" class="modal-x" onclick="fmCloseUpload()" title="关闭">×</button></div>
    <div class="modal-body">
      <div class="drop-zone" id="fm-drop">拖拽文件 / 文件夹到此处</div>
      <input type="file" id="fm-file-input" multiple style="display:none">
      <input type="file" id="fm-dir-input" webkitdirectory style="display:none">
      <div class="up-pickers">
        <button type="button" class="btn" onclick="document.getElementById('fm-file-input').click()">📄 选择文件</button>
        <button type="button" class="btn" onclick="document.getElementById('fm-dir-input').click()">📁 选择文件夹</button>
      </div>
      <div class="filelist" id="fm-filelist"></div>
      <div class="progress-wrap" id="fm-progress-wrap" style="display:none"><div class="progress-bar" id="fm-progress-bar"></div></div>
      <div class="upmsg" id="fm-upmsg"></div>
    </div>
    <div class="modal-foot">
      <span class="mut" style="font-size:12px" id="fm-upinfo"></span>
      <span style="display:flex;gap:8px">
        <button class="btn" type="button" onclick="fmCloseUpload()">取消</button>
        <button class="btn" type="button" id="fm-up-pause" style="display:none" onclick="fmUpPause()">暂停</button>
        <button class="btn primary" type="button" id="fm-upbtn" onclick="fmDoUpload()">开始上传</button>
      </span>
    </div>
  </div>
</div>
<div class="modal-mask" id="fm-props-modal">
  <div class="modal" style="max-width:520px">
    <div class="modal-head"><span>📄 属性</span><button type="button" class="modal-x" onclick="fmPropsClose()" title="关闭">×</button></div>
    <div class="modal-body">
      <div class="props-head">
        <span class="props-icon" id="fm-props-icon">📄</span>
        <div style="min-width:0"><div id="fm-props-name" class="props-name"></div><div id="fm-props-sub" class="mut" style="font-size:12px"></div></div>
      </div>
      <table class="props-table" id="fm-props-table"></table>
    </div>
    <div class="modal-foot" style="justify-content:flex-end">
      <button class="btn" type="button" onclick="fmPropsClose()">关闭</button>
    </div>
  </div>
</div>
<div class="modal-mask" id="fm-share-modal">
  <div class="modal">
    <div class="modal-head"><span>🔗 分享</span><button type="button" class="modal-x" onclick="fmShareClose()" title="关闭">×</button></div>
    <div class="modal-body">
      <div id="fm-share-target" class="mut" style="font-size:13px;word-break:break-all;margin-bottom:12px"></div>
      <label for="fm-share-expire" style="margin-top:0">有效期</label>
      <select id="fm-share-expire" class="conflict-sel" data-seg-block="1" aria-label="分享有效期" style="width:100%;padding:8px 10px" onchange="fmShareExpireChange()">
        <option value="0">永久有效</option>
        <option value="3600">1 小时</option>
        <option value="86400">1 天</option>
        <option value="604800">7 天</option>
        <option value="2592000">30 天</option>
        <option value="custom">自定义…</option>
      </select>
      <div class="fm-share-custom" id="fm-share-custom">
        <input id="fm-share-num" type="number" min="1" step="1" value="30" inputmode="numeric" autocomplete="off">
        <select id="fm-share-unit" class="conflict-sel" aria-label="自定义有效期单位">
          <option value="60">分钟</option>
          <option value="3600">小时</option>
          <option value="86400">天</option>
        </select>
      </div>
      <div class="mut" id="fm-share-unit-hint" style="font-size:11.5px;margin-top:4px;display:none">最短 1 分钟，最长 10 年</div>
      <label for="fm-share-pass">访问密码（可选，至少 4 位）</label>
      <input id="fm-share-pass" type="text" maxlength="64" autocomplete="off" placeholder="留空表示不需要密码">
      <label for="fm-share-maxdl">下载次数上限（0 = 不限）</label>
      <input id="fm-share-maxdl" type="number" min="0" max="1000000" step="1" value="0">
      <label for="fm-share-note">备注（可选，最多 200 字）</label>
      <input id="fm-share-note" type="text" maxlength="200" autocomplete="off" placeholder="例如：给某某的安装包">
      <div id="fm-share-result" style="display:none;margin-top:14px">
        <label style="margin-top:0" id="fm-share-result-label">分享链接</label>
        <div style="display:flex;gap:8px" id="fm-share-single-row">
          <input id="fm-share-url" type="text" readonly onclick="this.select()" style="flex:1;font-family:var(--mono);font-size:12px">
          <button class="btn" type="button" onclick="fmCopyText(document.getElementById('fm-share-url'),this)">复制</button>
        </div>
        <div id="fm-share-multi-row" style="display:none">
          <textarea id="fm-share-urls" rows="6" readonly onclick="this.select()" style="font-family:var(--mono);font-size:12px"></textarea>
        </div>
        <div class="mut" style="font-size:12px;margin-top:6px">可随时在「设置 → 分享管理」中查看或取消。</div>
      </div>
      <div class="upmsg" id="fm-share-msg"></div>
    </div>
    <div class="modal-foot">
      <button class="btn" type="button" onclick="fmShareClose()">关闭</button>
      <button class="btn primary" type="button" id="fm-share-btn" onclick="fmShareCreate()">创建分享</button>
    </div>
  </div>
</div>
<?php
$__tcfg = fm_config();
$__totpOn = !empty($__tcfg['totp_enabled']) && !empty($__tcfg['totp_secret']);
$__totpSecret = (!$__totpOn && !empty($__tcfg['totp_secret'])) ? (string)$__tcfg['totp_secret'] : '';
$__totpUri = $__totpSecret !== '' ? fm_totp_uri($__totpSecret, fm_current_user()) : '';
$__totpQr = ($__totpSecret !== '' && $__totpUri !== '') ? fm_qr_svg($__totpUri) : '';
$__trustTtl = fm_totp_trust_ttl();
$__trustRemain = $__totpOn ? fm_totp_trust_remaining() : 0;
if ($__trustTtl > 0) {
    if ($__trustTtl % 86400 === 0)     { $__ttVal = $__trustTtl / 86400; $__ttUnit = 'd'; }
    elseif ($__trustTtl % 3600 === 0)  { $__ttVal = $__trustTtl / 3600;  $__ttUnit = 'h'; }
    else                               { $__ttVal = (int)round($__trustTtl / 60); $__ttUnit = 'm'; }
} else { $__ttVal = 0; $__ttUnit = 'd'; }
?>
<div class="modal-mask" id="fm-set-totp">
  <div class="modal">
    <div class="modal-head"><span>🔐 两步验证（TOTP）</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
<?php if ($__totpOn): ?>
    <div class="modal-body">
      <div class="flash ok" style="margin:0 0 12px">✓ 两步验证已启用，登录时需要输入验证器中的 6 位动态验证码。</div>
      <form method="post" id="fm-totp-disable" style="margin-bottom:14px">
        <input type="hidden" name="action" value="totpdisable">
        <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
        <label for="pp-totp-cur" style="margin-top:0">当前密码（关闭验证）</label>
        <input id="pp-totp-cur" type="password" name="curpass" required autocomplete="current-password">
        <div class="mut" style="font-size:12px;margin:8px 0 0">关闭后登录将只校验密码。</div>
      </form>
      <div style="border-top:1px solid var(--border);padding-top:14px">
        <div style="font-weight:600;font-size:13.5px;margin-bottom:4px">信任设备</div>
        <div class="mut" style="font-size:12px;line-height:1.7">通过动态验证码登录后，在信任时长内再次登录可跳过两步验证（仅当前浏览器）。</div>
        <div id="fm-totp-trust-status" data-remain="<?= (int)$__trustRemain ?>" style="margin:9px 0;font-size:12.5px;line-height:1.7">
<?php if ($__trustRemain > 0): ?>
          <span style="color:var(--ok)">● 当前浏览器已信任</span>，剩余 <b id="fm-totp-trust-left" style="font-family:var(--mono)"><?= fm_e(fm_format_countdown($__trustRemain)) ?></b>
<?php else: ?>
          <span class="mut">当前浏览器未处于信任期</span>
<?php endif; ?>
        </div>
        <form method="post">
          <input type="hidden" name="action" value="totptrust">
          <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
          <label for="pp-trust-num" style="margin-top:0">自定义信任时长（0 = 不信任，每次登录都需验证）</label>
          <div style="display:flex;gap:8px">
            <input id="pp-trust-num" type="number" name="trustnum" value="<?= (int)$__ttVal ?>" min="0" max="365" step="1" style="flex:1;min-width:0">
            <div class="fm-seg" id="fm-trust-unit" role="group" aria-label="信任时长单位">
              <input type="hidden" name="trustunit" value="<?= fm_e($__ttUnit) ?>">
              <button type="button" class="fm-seg-btn<?= $__ttUnit === 'm' ? ' active' : '' ?>" data-val="m" aria-pressed="<?= $__ttUnit === 'm' ? 'true' : 'false' ?>" onclick="fmTrustUnitPick(this)">分钟</button>
              <button type="button" class="fm-seg-btn<?= $__ttUnit === 'h' ? ' active' : '' ?>" data-val="h" aria-pressed="<?= $__ttUnit === 'h' ? 'true' : 'false' ?>" onclick="fmTrustUnitPick(this)">小时</button>
              <button type="button" class="fm-seg-btn<?= $__ttUnit === 'd' ? ' active' : '' ?>" data-val="d" aria-pressed="<?= $__ttUnit === 'd' ? 'true' : 'false' ?>" onclick="fmTrustUnitPick(this)">天</button>
            </div>
          </div>
          <div class="mut" style="font-size:12px;margin:6px 0 0">保存后当前浏览器立即进入新的信任期；最长 365 天。</div>
          <div style="display:flex;justify-content:flex-end;margin-top:10px">
            <button class="btn primary" type="submit">保存信任时长</button>
          </div>
        </form>
      </div>
    </div>
    <div class="modal-foot" style="justify-content:flex-end">
      <button class="btn" type="button" onclick="fmCloseSet()">完成</button>
      <button class="btn danger" type="submit" form="fm-totp-disable">关闭两步验证</button>
    </div>
<?php elseif ($__totpSecret !== ''): ?>
    <div class="modal-body">
      <div class="mut" style="font-size:12.5px;margin-bottom:10px">请用验证器 App（Google Authenticator、Microsoft Authenticator、1Password 等）扫描下方二维码，或手动输入密钥，然后输入生成的 6 位验证码完成启用。</div>
      <div class="fm-qr-box"><?= $__totpQr !== '' ? $__totpQr : '<div class="mut">二维码生成失败，请使用下方密钥手动添加</div>' ?></div>
      <label style="margin-top:0">密钥（Base32）</label>
      <div class="fm-code-row"><input id="fm-totp-secret" type="text" readonly value="<?= fm_e($__totpSecret) ?>" style="font-family:var(--mono)"><button class="btn" type="button" onclick="fmCopyText(document.getElementById('fm-totp-secret'),this)">复制</button></div>
      <label>otpauth URI</label>
      <div class="fm-code-row"><input id="fm-totp-uri" type="text" readonly value="<?= fm_e($__totpUri) ?>" style="font-family:var(--mono);font-size:11.5px"><button class="btn" type="button" onclick="fmCopyText(document.getElementById('fm-totp-uri'),this)">复制</button></div>
      <form method="post" style="margin-top:12px">
        <input type="hidden" name="action" value="totpconfirm">
        <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
        <label for="pp-totp-code">验证器中的 6 位验证码</label>
        <input id="pp-totp-code" type="text" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required autocomplete="one-time-code" autocapitalize="off" spellcheck="false" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,6)" style="text-align:center;letter-spacing:6px;font-size:18px">
        <div class="modal-foot" style="padding:14px 0 0;border:none;justify-content:flex-end">
          <button class="btn" type="submit" form="fm-totp-cancel" style="margin-right:auto">取消启用</button>
          <button class="btn primary" type="submit">验证并启用</button>
        </div>
      </form>
      <form method="post" id="fm-totp-cancel" style="display:none">
        <input type="hidden" name="action" value="totpcancel">
        <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      </form>
    </div>
<?php else: ?>
    <form method="post">
      <input type="hidden" name="action" value="totpstart">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <div class="mut" style="font-size:13px;line-height:1.8">启用后，登录时需要同时输入密码和验证器 App 中的 6 位动态验证码，可大幅提高账号安全性。</div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">生成密钥并启用</button>
      </div>
    </form>
<?php endif; ?>
  </div>
</div>
<div class="modal-mask" id="fm-set-user">
  <div class="modal">
    <div class="modal-head"><span>👤 修改用户名</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeuser">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <label for="pp-user" style="margin-top:0">用户名</label>
        <input id="pp-user" type="text" name="username" value="<?= fm_e(fm_current_user()) ?>" required minlength="2" maxlength="32" autocomplete="username">
        <div class="mut" style="font-size:12px;margin:8px 0 0">用户名仅用于登录与顶部栏显示，修改无需验证密码。</div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存用户名</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-pass">
  <div class="modal">
    <div class="modal-head"><span>🔑 修改密码</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changepass">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <div class="modal-body">
        <label for="pp-cur" style="margin-top:0">当前密码</label>
        <input id="pp-cur" type="password" name="curpass" required autocomplete="current-password">
        <label for="pp-new">新密码（至少 6 位）</label>
        <input id="pp-new" type="password" name="newpass" required minlength="6" autocomplete="new-password">
        <label for="pp-new2">确认新密码</label>
        <input id="pp-new2" type="password" name="newpass2" required minlength="6" autocomplete="new-password">
        <div class="mut" style="font-size:12px;margin:8px 0 0">密码加密存储，请牢记新密码。</div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">修改密码</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-email">
  <div class="modal">
    <div class="modal-head"><span>📧 邮箱绑定</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeemail">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <?php $boundEmail = fm_bound_email(); ?>
      <div class="modal-body">
        <label for="pp-email" style="margin-top:0">绑定邮箱</label>
        <input id="pp-email" type="email" name="email" value="<?= fm_e($boundEmail) ?>" placeholder="you@example.com" autocomplete="email" maxlength="254">
        <div class="mut" style="font-size:12px;margin:4px 0 0"><?= $boundEmail !== '' ? '已绑定：<b style="color:var(--text)">' . fm_e($boundEmail) . '</b>，当前登录方式：邮箱+密码；留空提交可解除绑定。' : '无需邮件验证，绑定后立即生效；登录将改用邮箱+密码，标题栏仍显示用户名。' ?></div>
        <label for="pp-cur5">当前密码（验证）</label>
        <input id="pp-cur5" type="password" name="curpass" required autocomplete="current-password">
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit"><?= $boundEmail !== '' ? '修改邮箱' : '绑定邮箱' ?></button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-root">
  <div class="modal">
    <div class="modal-head"><span>📂 根目录设置</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeroot">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <label for="pp-root" style="margin-top:0">管理器根目录（服务器绝对路径）</label>
        <input id="pp-root" type="text" name="rootpath" value="<?= fm_e(fm_config_raw_root()) ?>" placeholder="<?= fm_e(fm_root()) ?>" autocomplete="off">
        <div class="mut" style="font-size:12px;margin:6px 0 0;word-break:break-all">留空 = 使用管理器所在目录（<?= fm_e(fm_root()) ?>）。可填写任意文件夹绝对路径，不存在会尝试创建；立即生效。</div>
        <label for="pp-cur3">当前密码（验证）</label>
        <input id="pp-cur3" type="password" name="curpass" required autocomplete="current-password">
        <div class="mut" style="font-size:12px;margin:8px 0 0;color:var(--warn)">⚠ 危险操作：根目录可设为服务器任意路径，请谨慎填写。</div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存根目录</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-edit">
  <div class="modal">
    <div class="modal-head"><span>✏️ 查看与编辑</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeset">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <label for="pp-max" style="margin-top:0">单文件查看/编辑上限（MB）</label>
        <input id="pp-max" type="number" name="maxtext" value="<?= fm_max_text() > 0 ? round(fm_max_text() / 1048576, 2) : '' ?>" min="0.1" max="1024" step="0.1">
        <div class="mut" style="font-size:12px;margin:4px 0 0">当前：<?= fm_e(fm_size(fm_max_text())) ?>，超过上限的文件只能下载查看；清空恢复默认 2MB。</div>
        <label for="pp-exts">可编辑的文件类型（逗号分隔扩展名）</label>
        <input id="pp-exts" type="text" name="textexts" value="<?= fm_e(fm_text_exts()) ?>" autocomplete="off">
        <div class="mut" style="font-size:12px;margin:4px 0 0">如 txt,md,php；无扩展名的文件始终可编辑；清空恢复默认列表。</div>
        <label for="pp-ub">上传黑名单（逗号分隔扩展名，留空不限制）</label>
        <input id="pp-ub" type="text" name="upblack" value="<?= fm_e(fm_up_blacklist()) ?>" placeholder="例如：php,exe,sh" autocomplete="off">
        <div class="mut" style="font-size:12px;margin:4px 0 0">命中黑名单的文件将被拒绝上传、新建与重命名，防止密码泄露后被传 WebShell。</div>
        <label for="pp-cur4">当前密码（验证）</label>
        <input id="pp-cur4" type="password" name="curpass" required autocomplete="current-password">
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存设置</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-guest">
  <div class="modal">
    <div class="modal-head"><span>🧐 访问设置</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeguest">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <label style="display:flex;align-items:flex-start;gap:8px;margin-top:0;cursor:pointer">
          <input type="checkbox" name="guest" value="1" <?= fm_guest_allowed() ? 'checked' : '' ?> style="width:auto;margin-top:3px">
          <span style="color:var(--text);font-size:13.5px">允许游客浏览（只读：可查看、可下载，不能修改）</span>
        </label>
        <div class="mut" style="font-size:12px;margin:4px 0 0">取消勾选并保存后，任何人访问都需先登录。</div>
        <div class="mut" style="font-size:12px;margin:4px 0 0;color:var(--warn)">⚠ 修改需验证当前密码，保存后立即生效。</div>
        <label for="pp-cur6">当前密码（验证）</label>
        <input id="pp-cur6" type="password" name="curpass" required autocomplete="current-password">
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存访问设置</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-hide">
  <div class="modal">
    <div class="modal-head"><span>🚫 文件屏蔽</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changehide">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <label for="pp-hide" style="margin-top:0">自定义屏蔽列表（每行一个，支持 * 通配）</label>
        <textarea id="pp-hide" name="hidelist" rows="5"><?= fm_e(implode("\n", fm_config_hide())) ?></textarea>
        <?php
        /* 规则类型摘要：自动检测每条规则是文件还是文件夹（存在时） */
        $__customSet = array();
        foreach (fm_config_hide() as $h) { $h2 = fm_safe_filename($h); if ($h2 !== '') $__customSet[] = $h2; }
        $__rules = fm_hide_list();
        ?>
        <div class="hide-rules">
          <div class="hide-rules-head">当前生效规则（<?= count($__rules) ?> 条，含内置）</div>
          <?php foreach ($__rules as $__r):
              $__isCustom = in_array($__r, $__customSet, true);
              if (strpos($__r, '*') !== false) { $__ico = '🔍'; $__t = '通配符'; }
              else {
                  $__p = fm_root() . '/' . $__r;
                  if (is_dir($__p))       { $__ico = '📁'; $__t = '文件夹'; }
                  elseif (is_file($__p))  { $__ico = '📄'; $__t = '文件'; }
                  else                    { $__ico = '❓'; $__t = '未找到'; }
              }
          ?>
          <div class="hide-rule"><span class="hide-rule-ico"><?= $__ico ?></span><span class="hide-rule-name"><?= fm_e($__r) ?></span><span class="hide-rule-meta"><?= $__t ?><?= $__isCustom ? ' · 自定义' : ' · 内置' ?></span></div>
          <?php endforeach; ?>
          <?php if (!count($__rules)): ?><div class="hide-rule" style="border:none;color:var(--muted)">（无）</div><?php endif; ?>
        </div>
        <div class="mut" style="font-size:12px;margin:4px 0 0">内置默认屏蔽 .htaccess、.user.ini；系统核心文件另行保护。📁/📄 按实际存在识别；❓ 表示目标当前不存在但规则依然生效。清空提交 = 恢复默认。</div>
        <label for="pp-cur7">当前密码（验证）</label>
        <input id="pp-cur7" type="password" name="curpass" required autocomplete="current-password">
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存屏蔽列表</button>
      </div>
    </form>
  </div>
</div>
<div class="modal-mask" id="fm-set-enc">
  <div class="modal">
    <div class="modal-head"><span>🔒 文件夹加密</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeenc">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <div class="modal-body">
        <?php $encList = fm_enc_list(); if (count($encList)): ?>
        <div class="mut" style="font-size:12px;margin:0 0 6px">已加密（<?= count($encList) ?> 个）：</div>
        <?php foreach ($encList as $__ep => $__eh):
            $__exists = is_dir(fm_abs($__ep));
        ?>
        <div style="display:flex;align-items:center;gap:8px;padding:4px 0;font-size:13px">
          <span style="flex:1;min-width:0;word-break:break-all"><?= fm_e($__ep) ?><?= $__exists ? '' : ' <span style="color:var(--warn)">（不存在）</span>' ?></span>
          <button class="btn sm danger" type="button" onclick='fmEncDel(<?= fm_js($__ep) ?>)'>解除</button>
        </div>
        <?php endforeach; ?>
        <?php else: ?>
        <div class="mut" style="font-size:12px;margin:0 0 8px">尚未加密任何文件夹。</div>
        <?php endif; ?>
        <label for="pp-encpath" style="margin-top:10px">要加密的文件夹（相对根目录，支持手输）</label>
        <div class="enc-pick">
          <input id="pp-encpath" type="text" name="encpath" placeholder="例如：docs/private，点 📁 选择" autocomplete="off" required>
          <button class="enc-pick-btn" type="button" id="fm-enc-toggle" title="选择文件夹" tabindex="-1">📁</button>
          <div class="enc-pick-menu" id="fm-enc-menu"><div id="fm-enc-list"></div></div>
        </div>
        <label for="pp-encpass">访问密码（游客解锁用，至少 4 位）</label>
        <input id="pp-encpass" type="text" name="encpass" autocomplete="off" minlength="4" maxlength="128">
        <div class="mut" style="font-size:12px;margin:4px 0 0">密码只存哈希，无法找回；已有加密的文件夹重新提交 = 修改密码。管理员登录后无需密码直接访问。</div>
        <label for="pp-cur8">当前密码（验证）</label>
        <input id="pp-cur8" type="password" name="curpass" required autocomplete="current-password">
        <div class="mut" style="font-size:12px;margin:4px 0 0;color:var(--warn)">⚠ 解除加密同样需验证当前密码。</div>
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存加密设置</button>
      </div>
    </form>
  </div>
</div>
<script>
var FM_ENC_DIRS=<?= json_encode(array_values(fm_enc_dir_options()), JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
</script>
<div class="modal-mask" id="fm-set-idle">
  <div class="modal">
    <div class="modal-head"><span>⏱ 闲置自动登出</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <form method="post">
      <input type="hidden" name="action" value="changeidle">
      <input type="text" name="fm_username" value="<?= fm_e(fm_current_user()) ?>" autocomplete="username" style="display:none" tabindex="-1" aria-hidden="true">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <?php
      $__it = fm_idle_timeout();
      if ($__it > 0) {
          if ($__it % 86400 === 0)      { $__iv = $__it / 86400; $__iu = 'd'; }
          elseif ($__it % 3600 === 0)   { $__iv = $__it / 3600;  $__iu = 'h'; }
          else                          { $__iv = (int)round($__it / 60); $__iu = 'm'; }
      } else { $__iv = 0; $__iu = 'h'; }
      ?>
      <div class="modal-body">
        <label for="pp-idle" style="margin-top:0">闲置自动登出</label>
        <div style="display:flex;gap:8px">
          <input id="pp-idle" type="number" name="idletime" value="<?= (int)$__iv ?>" min="0" step="1" style="flex:1">
          <select name="idleunit" class="pp-unit" aria-label="闲置登出时长单位">
            <option value="h"<?= $__iu === 'h' ? ' selected' : '' ?>>小时</option>
            <option value="m"<?= $__iu === 'm' ? ' selected' : '' ?>>分钟</option>
            <option value="d"<?= $__iu === 'd' ? ' selected' : '' ?>>天</option>
          </select>
        </div>
        <div class="mut" style="font-size:12px;margin:4px 0 0">0 = 关闭自动登出；留空提交 = 恢复默认 12 小时；最长 30 天。每次点击、按键、页面请求都会重新计时，倒计时最后 5 分钟在顶栏提醒。</div>
        <label for="pp-cur9">当前密码（验证）</label>
        <input id="pp-cur9" type="password" name="curpass" required autocomplete="current-password">
      </div>
      <div class="modal-foot" style="justify-content:flex-end">
        <button class="btn" type="button" onclick="fmCloseSet()">取消</button>
        <button class="btn primary" type="submit">保存设置</button>
      </div>
    </form>
  </div>
</div>
<?php endif; endif; ?>
<div class="modal-mask" id="fm-set-about">
  <div class="modal">
    <div class="modal-head"><span>关于</span><button type="button" class="modal-x" onclick="fmCloseSet()" title="关闭">×</button></div>
    <div class="modal-body" style="padding:20px 22px 16px">
      <div style="display:flex;align-items:center;gap:10px;justify-content:center;margin-bottom:14px">
        <img src="<?= fm_favicon() ?>" alt="" style="width:36px;height:36px;border-radius:9px;display:block">
        <span style="font-size:17px;font-weight:700"><?= FM_TITLE ?></span>
        <span style="background:var(--panel2);border:1px solid var(--border);border-radius:99px;padding:2px 10px;font-size:12px;color:var(--muted)">v<?= FM_VERSION ?></span>
      </div>
      <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 14px;border-bottom:1px solid var(--border);font-size:13px">
          <span class="mut">构建号</span><span style="font-family:var(--mono);color:var(--text)"><?= fm_e(FM_BUILD) ?></span>
        </div>
<?php if (fm_is_authed()): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 14px;border-bottom:1px solid var(--border);font-size:13px">
          <span class="mut">PHP 版本</span><span style="color:var(--text)"><?= fm_e(PHP_VERSION) ?></span>
        </div>
<?php endif; ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 14px;font-size:13px">
          <span class="mut">主机</span><span style="color:var(--text);word-break:break-all;text-align:right"><?= fm_e(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '-') ?></span>
        </div>
      </div>
      <div class="mut" style="font-size:12px;line-height:1.7;background:var(--panel2);border-radius:8px;padding:8px 12px">💡 核对服务器文件版本：查看页面源码中的 <code style="color:var(--text)">&lt;!-- FM build … --&gt;</code></div>
    </div>
    <div class="modal-foot" style="justify-content:flex-end">
      <button class="btn primary" type="button" onclick="fmCloseSet()">关闭</button>
    </div>
  </div>
</div>
<?php
}

function fm_page_foot($note = '') {
    $flash = fm_take_flash();
    ?><?php if ($flash): ?><div class="toast <?= fm_e($flash['type']) ?>" id="fm-toast"><?= fm_e($flash['msg']) ?></div><?php endif; ?>
<div class="modal-mask" id="fm-dialog" onclick="if(event.target===this)fmDlgClose()">
  <div class="modal dialog-sm">
    <div class="modal-head"><span id="fm-dlg-title">提示</span><button type="button" class="modal-x" onclick="fmDlgClose()" title="关闭">×</button></div>
    <div class="modal-body">
      <div id="fm-dlg-msg"></div>
      <input type="text" id="fm-dlg-input" style="display:none" autocomplete="off">
      <div id="fm-dlg-err" class="upmsg err"></div>
    </div>
    <div class="modal-foot" style="justify-content:flex-end">
      <button class="btn" type="button" id="fm-dlg-cancel" onclick="fmDlgClose()">取消</button>
      <button class="btn primary" type="button" id="fm-dlg-ok" onclick="fmDlgConfirm()">确定</button>
    </div>
  </div>
</div>
<div id="fm-more-menu" class="dd-menu">
  <a class="dd-item" id="m-view" href="#">查看</a>
  <a class="dd-item" id="m-edit" href="#">编辑</a>
  <a class="dd-item" id="m-dl" href="#">下载</a>
  <a class="dd-item" id="m-extract" href="#">解压</a>
  <a class="dd-item" id="m-rename" href="javascript:void(0)">重命名</a>
  <a class="dd-item" id="m-copy" href="javascript:void(0)">复制</a>
  <button class="dd-item" id="m-share" type="button">分享</button>
  <button class="dd-item" id="m-props" type="button">属性</button>
  <a class="dd-item" id="m-del" href="javascript:void(0)" style="color:var(--err)">删除</a>
</div>
<div class="footer">
        <?php if ($note) echo fm_e($note); ?>
    </div>
    <script src="<?= fm_e(fm_self()) ?>js/script.js?v=<?= (int)@filemtime(__DIR__ . '/js/script.js') ?>"></script>
</body>
</html>
<?php
}

/* ---------- 页面：首次设置密码 ---------- */

function fm_render_setup() {
    $writable = is_writable(__DIR__);
    /* 配置文件残留（仅删 hash 行场景）时预填原用户名，避免重新初始化时误改 */
    $existUser = 'admin';
    if (is_file(FM_CONFIG)) { $d = @include FM_CONFIG; if (is_array($d) && !empty($d['user']) && is_string($d['user'])) $existUser = $d['user']; }
    fm_page_head('初始设置', null, 'auth-body');
    ?>
<div class="auth-wrap"><div class="card">
  <h1>🎉 欢迎使用</h1>
  <p class="sub">首次部署，请先设置管理密码</p>
  <form method="post" action="<?= fm_e(fm_self()) ?>">
    <input type="hidden" name="action" value="setup">
    <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    <label for="u">用户名</label>
    <input id="u" type="text" name="username" value="<?= fm_e($existUser) ?>" required minlength="2" maxlength="32" autocomplete="username">
    <label for="p1">管理密码（至少 6 位）</label>
    <input id="p1" type="password" name="password" required minlength="6" autofocus autocomplete="new-password">
    <label for="p2">确认密码</label>
    <input id="p2" type="password" name="password2" required minlength="6" autocomplete="new-password">
    <button class="btn primary" type="submit">设置密码并进入</button>
  </form>
  <div class="hint">
    · 密码经 <b>password_hash</b> 加密后保存到 fm_config.php<br>
    · 忘记密码：删除服务器上的 <b>fm_config.php</b>，或仅删除其中的 <b>hash</b> 行，均可重新设置（仅删 hash 行时其余配置保留）<br>
    · 或使用配套的 <b>password-gen.php</b> 生成新哈希替换，保留其他设置<br>
    <?php if (!$writable): ?><b>⚠ 当前目录不可写，可能无法保存配置，请检查权限！</b><br><?php endif; ?>
    · 当前 PHP 版本：<?= PHP_VERSION ?>
  </div>
</div></div>
<?php
    fm_page_foot();
}



/* ---------- 页面：操作日志 / 服务器信息 / 磁盘占用 ---------- */


function fm_render_logs() {
    fm_log_prune();
    $filters = array(
        'user' => isset($_GET['user']) ? trim((string)$_GET['user']) : '',
        'ip' => isset($_GET['ip']) ? trim((string)$_GET['ip']) : '',
        'action' => isset($_GET['action']) ? trim((string)$_GET['action']) : '',
        'q' => isset($_GET['q']) ? trim((string)$_GET['q']) : '',
        'from' => isset($_GET['from']) ? trim((string)$_GET['from']) : '',
        'to' => isset($_GET['to']) ? trim((string)$_GET['to']) : '',
    );
    if (isset($_GET['export'])) {
        list($totalE, $rowsE) = fm_log_query($filters, 1000000, 0);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="fm_logs_' . date('Ymd_His') . '.csv"');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'w');
        fputcsv($fp, array('时间', '用户', 'IP', '操作', '详情'));
        foreach ($rowsE as $e) {
            fputcsv($fp, array(
                isset($e['t']) ? $e['t'] : '', isset($e['user']) ? $e['user'] : '',
                isset($e['ip']) ? $e['ip'] : '', isset($e['action']) ? $e['action'] : '',
                isset($e['detail']) ? $e['detail'] : '',
            ));
        }
        fclose($fp);
        exit;
    }
    $per = 50;
    $page = max(1, (int)(isset($_GET['page']) ? $_GET['page'] : 1));
    list($total, $entries) = fm_log_query($filters, $per, ($page - 1) * $per);
    $pages = max(1, (int)ceil($total / $per));
    if ($page > $pages) $page = $pages;
    $qs = array_filter($filters, function ($v) { return $v !== ''; });
    $base = '?logs=1' . ($qs ? '&' . http_build_query($qs) : '');
    $ret = fm_log_retention_days();
    fm_page_head('操作日志', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">📋 操作日志</span></div>
  <div class="panel" style="padding:12px 14px;margin-bottom:12px">
    <div class="log-filter-head">
      <button class="btn primary" type="button" id="fm-log-filter-toggle" aria-expanded="<?= $qs ? 'true' : 'false' ?>" aria-controls="fm-log-filter-form" onclick="fmLogFilterToggle()">🔍 筛选</button>
      <a class="btn" href="?logs=1">重置</a>
      <a class="btn" href="<?= fm_e($base . '&export=csv') ?>">⬇ 导出 CSV</a>
      <?php if ($qs): ?><span class="mut" style="font-size:12px">已应用 <?= count($qs) ?> 个筛选条件</span><?php endif; ?>
    </div>
    <form method="get" action="" class="log-filter" id="fm-log-filter-form"<?= $qs ? '' : ' style="display:none"' ?>>
      <input type="hidden" name="logs" value="1">
      <label>用户<input type="text" name="user" value="<?= fm_e($filters['user']) ?>" placeholder="用户名"></label>
      <label>IP<input type="text" name="ip" value="<?= fm_e($filters['ip']) ?>" placeholder="IP"></label>
      <label>操作<input type="text" name="action" value="<?= fm_e($filters['action']) ?>" placeholder="操作类型"></label>
      <label>关键词<input type="text" name="q" value="<?= fm_e($filters['q']) ?>" placeholder="详情关键词"></label>
      <label>开始日期<input type="date" name="from" value="<?= fm_e($filters['from']) ?>"></label>
      <label>结束日期<input type="date" name="to" value="<?= fm_e($filters['to']) ?>"></label>
      <div class="log-filter-btns">
        <button class="btn primary" type="submit">应用筛选</button>
      </div>
    </form>
  </div>
  <div class="toolbar">
    <span class="mut" style="font-size:12px">共 <?= (int)$total ?> 条记录 · 第 <?= (int)$page ?> / <?= (int)$pages ?> 页</span>
    <span class="spacer"></span>
    <form method="post" action="" class="log-ret-form">
      <input type="hidden" name="action" value="setlogretention">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <label class="mut" style="margin:0;font-size:12px;display:inline-flex;align-items:center;gap:4px">自动清理
        <input type="number" name="days" min="0" max="3650" value="<?= (int)$ret ?>" style="width:64px;padding:5px 6px;font-size:12px"> 天前
      </label>
      <button class="btn sm" type="submit">保存</button>
    </form>
    <form method="post" action="">
      <input type="hidden" name="action" value="clearlog">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <button class="btn danger" type="button" onclick="fmConfirmForm(this.form,'清空操作日志','确定清空操作日志吗？','清空',true)">🗑 清空日志</button>
    </form>
  </div>
  <div class="panel">
  <div class="table-wrap"><table>
  <thead><tr><th style="width:150px">时间</th><th style="width:90px">用户</th><th class="hide-sm" style="width:130px">IP</th><th style="width:110px">操作</th><th>详情</th></tr></thead>
  <tbody>
  <?php if (empty($entries)): ?>
  <tr><td colspan="5"><div class="empty">暂无日志</div></td></tr>
  <?php else: foreach ($entries as $e): ?>
  <tr>
    <td class="mut"><?= fm_e(isset($e['t']) ? $e['t'] : '') ?></td>
    <td><?= fm_e(isset($e['user']) ? $e['user'] : '') ?></td>
    <td class="mut hide-sm"><?= fm_e(isset($e['ip']) ? $e['ip'] : '') ?></td>
    <td><span class="mut"><?= fm_e(isset($e['action']) ? $e['action'] : '') ?></span></td>
    <td style="white-space:normal;word-break:break-all"><?= fm_e(isset($e['detail']) ? $e['detail'] : '') ?></td>
  </tr>
  <?php endforeach; endif; ?>
  </tbody>
  </table></div>
  </div>
  <?php if ($pages > 1): ?>
  <div class="pager">
    <?php if ($page > 1): ?><a class="btn sm" href="<?= fm_e($base . '&page=' . ($page - 1)) ?>">上一页</a><?php endif; ?>
    <?php for ($i = 1; $i <= $pages; $i++): if ($pages > 9 && abs($i - $page) > 2 && $i !== 1 && $i !== $pages) continue; ?>
      <a class="btn sm<?= $i === $page ? ' primary' : '' ?>" href="<?= fm_e($base . '&page=' . $i) ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a class="btn sm" href="<?= fm_e($base . '&page=' . ($page + 1)) ?>">下一页</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="mut" style="font-size:12px;margin-top:10px">日志保留天数当前为 <?= $ret > 0 ? $ret . ' 天（0 表示永久保留）' : '永久' ?>；日志文件超过 512KB 会保留最近记录。</div>
</div>
<?php
    fm_page_foot();
}

function fm_render_info() {
    /* 磁盘信息在部分主机被禁用或受 open_basedir 限制，逐项防御，避免 500 */
    $diskTotal = false; $diskFree = false;
    $dis = ini_get('disable_functions');
    $diskTsOk = function_exists('disk_total_space') && (function_exists('ini_get') && stripos((string)ini_get('disable_functions'), 'disk_total_space') === false);
    $diskFsOk = function_exists('disk_free_space')  && (function_exists('ini_get') && stripos((string)ini_get('disable_functions'), 'disk_free_space')  === false);
    if ($diskTsOk) $diskTotal = @disk_total_space(fm_root());
    if ($diskFsOk) $diskFree  = @disk_free_space(fm_root());
    $rows = array(
        'PHP 版本' => PHP_VERSION,
        '运行方式（SAPI）' => php_sapi_name(),
        '服务器软件' => isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '未知',
        '当前根目录' => fm_root(),
    );
    if ($diskTotal !== false && $diskTotal > 0) $rows['磁盘总空间'] = fm_size($diskTotal);
    if ($diskFree  !== false && $diskFree  > 0) $rows['磁盘剩余空间'] = fm_size($diskFree);
    $rows += array(
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'post_max_size' => ini_get('post_max_size'),
        'memory_limit' => ini_get('memory_limit'),
        'max_execution_time' => ini_get('max_execution_time') . ' 秒',
        'ZipArchive 扩展' => class_exists('ZipArchive') ? '✓ 可用（打包/解压可用）' : '✗ 未安装（打包/解压不可用）',
        'mbstring 扩展' => function_exists('mb_strlen') ? '✓ 可用' : '✗ 未安装',
        '闲置自动登出' => fm_idle_timeout() > 0 ? ((($t = fm_idle_timeout()) % 86400 === 0) ? (($t / 86400) . ' 天') : (($t % 3600 === 0) ? (($t / 3600) . ' 小时') : (($t / 60) . ' 分钟'))) : '已禁用',
    );
    fm_page_head('服务器信息', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">🖥 服务器信息</span></div>
  <div class="panel">
  <table>
  <tbody>
  <?php foreach ($rows as $k => $v): ?>
  <tr><th style="width:200px"><?= fm_e($k) ?></th><td style="white-space:normal;word-break:break-all"><?= fm_e($v) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  </div>
  <div class="mut" style="font-size:12px;margin-top:10px">提示：上传大小受 upload_max_filesize 与 post_max_size 共同限制，需在 php.ini 中调整。</div>
</div>
<?php
    fm_page_foot();
}

function fm_render_disk() {
    $root = fm_root();
    $stats = array(); $totalSize = 0; $totalCount = 0; $truncated = false;
    $state = array('scanned' => 0, 'limit' => 20000, 'trunc' => false);
    $scan = function ($d, $depth) use (&$scan, &$state) {
        $size = 0; $cnt = 0;
        if ($state['scanned'] > $state['limit'] || $depth > 8) { $state['trunc'] = true; return array(0, 0); }
        $list = @scandir($d);
        if (!is_array($list)) return array(0, 0);
        foreach ($list as $n) {
            if ($n === '.' || $n === '..') continue;
            $state['scanned']++;
            $p = $d . '/' . $n;
            if (is_link($p)) continue;
            if (is_dir($p)) {
                $r = $scan($p, $depth + 1);
                $size += $r[0]; $cnt += $r[1];
            } else {
                $s = @filesize($p);
                $size += $s !== false ? $s : 0;
                $cnt++;
            }
        }
        return array($size, $cnt);
    };
    $items = @scandir($root);
    if (is_array($items)) {
        foreach ($items as $n) {
            if ($n === '.' || $n === '..') continue;
            if (FM_HIDE_CORE && fm_is_core($n)) continue;
            if (fm_hide_match($n)) continue;
            $p = $root . '/' . $n;
            if (is_dir($p)) {
                $r = $scan($p, 1);
                $stats[] = array('name' => $n, 'isdir' => true, 'size' => $r[0], 'cnt' => $r[1]);
                $totalSize += $r[0]; $totalCount += $r[1];
            } else {
                $s = @filesize($p);
                $stats[] = array('name' => $n, 'isdir' => false, 'size' => $s !== false ? $s : 0, 'cnt' => 1);
                $totalSize += $s !== false ? $s : 0; $totalCount++;
            }
            if ($state['scanned'] > $state['limit']) { $truncated = true; break; }
        }
    }
    usort($stats, function ($a, $b) { return $b['size'] - $a['size']; });
    fm_page_head('磁盘占用', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">📊 磁盘占用（<?= fm_e(fm_root()) ?>）</span></div>
  <div class="meta"><span>总计：<?= fm_e(fm_size($totalSize)) ?></span><span>文件数：<?= $totalCount ?></span><?php if ($truncated): ?><span style="color:var(--warn)">⚠ 目录过大，统计已截断（上限 20000 项）</span><?php endif; ?></div>
  <div class="panel">
  <table>
  <thead><tr><th>名称</th><th>类型</th><th>占用</th><th class="hide-sm">文件数</th><th style="width:160px">占比</th></tr></thead>
  <tbody>
  <?php foreach ($stats as $s): $pct = $totalSize > 0 ? round($s['size'] / $totalSize * 100, 1) : 0; ?>
  <tr>
    <td><a class="fm-file" href="?dir=<?= urlencode($s['isdir'] ? $s['name'] : fm_dirname_rel($s['name'])) ?>"><?= fm_icon($s['isdir'], $s['name']) ?> <?= fm_e($s['name']) ?></a></td>
    <td class="mut"><?= $s['isdir'] ? '文件夹' : '文件' ?></td>
    <td class="mut"><?= fm_e(fm_size($s['size'])) ?></td>
    <td class="mut hide-sm"><?= $s['isdir'] ? $s['cnt'] : '—' ?></td>
    <td><div style="background:var(--panel2);border-radius:99px;height:8px;overflow:hidden"><div style="height:100%;width:<?= $pct ?>%;background:var(--accent)"></div></div><span class="mut" style="font-size:11.5px"><?= $pct ?>%</span></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  </div>
</div>
<?php
    fm_page_foot();
}

/* ---------- 页面：登录 ---------- */

function fm_render_login() {
    $byEmail = fm_bound_email() !== '';
    fm_page_head('登录', null, 'auth-body');
    ?>
<div class="auth-wrap"><div class="card">
  <h1>🔐 <?= FM_TITLE ?></h1>
  <p class="sub"><?= $byEmail ? '请输入绑定邮箱与管理密码登录' : '请输入用户名与管理密码登录' ?></p>
  <div class="mut" style="font-size:12px;margin:-8px 0 12px;text-align:center">当前游客浏览：<?= fm_guest_allowed() ? '✓ 开启' : '✗ 已关闭（需登录后访问）' ?></div>
  <form method="post" action="<?= fm_e(fm_self()) ?>">
    <input type="hidden" name="action" value="login">
    <label for="u"><?= $byEmail ? '绑定邮箱' : '用户名' ?></label>
    <input id="u" type="<?= $byEmail ? 'email' : 'text' ?>" name="username" required maxlength="254" autocomplete="username" autofocus>
    <label for="p">管理密码</label>
    <input id="p" type="password" name="password" required autocomplete="current-password">
    <button class="btn primary" type="submit">登 录</button>
  </form>
  <a class="btn" href="<?= fm_e(fm_self()) ?>" style="margin-top:12px">← 返回主页</a>
</div></div>
<?php
    fm_page_foot();
}

/* ---------- 页面：文件夹解锁（游客） ---------- */

function fm_render_unlock($rel) {
    fm_page_head('文件夹已加密', null, 'auth-body');
    ?>
<div class="auth-wrap"><div class="card">
  <h1>🔒 文件夹已加密</h1>
  <p class="sub"><?= fm_e($rel) ?></p>
  <form method="post" action="<?= fm_e(fm_self()) ?>">
    <input type="hidden" name="action" value="unlock">
    <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    <input type="hidden" name="encpath" value="<?= fm_e($rel) ?>">
    <input type="hidden" name="to" value="<?= fm_e(fm_sanitize(isset($_GET['to']) ? (string)$_GET['to'] : '')) ?>">
    <label for="ep">访问密码</label>
    <input id="ep" type="password" name="encpass" required autocomplete="current-password" autofocus>
    <button class="btn primary" type="submit">解锁并进入</button>
  </form>
  <a class="btn" href="<?= fm_e(fm_self()) ?>" style="margin-top:12px">← 返回主页</a>
</div></div>
<?php
    fm_page_foot();
}

/* ---------- 页面：文件列表 ---------- */


/* ---------- 页面：回收站 ---------- */

function fm_render_trash() {
    $items = fm_trash_list();
    fm_page_head('回收站', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">回收站</span></div>
  <div class="toolbar">
    <span class="mut">共 <?= count($items) ?> 项 · 删除的文件会先移入回收站，可在此恢复</span>
    <span class="spacer"></span>
    <?php if ($items): ?>
    <form method="post" action="">
      <input type="hidden" name="action" value="trashempty">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <button class="btn danger" type="button" onclick="fmConfirmForm(this.form,'清空回收站','确定清空回收站吗？清空后不可恢复！','清空',true)">清空回收站</button>
    </form>
    <?php endif; ?>
  </div>
  <div class="panel"><div class="table-wrap">
    <table>
      <thead><tr><th>名称</th><th class="hide-sm">原位置</th><th class="hide-sm">大小</th><th class="hide-sm">删除时间</th><th style="text-align:right">操作</th></tr></thead>
      <tbody>
<?php if (!$items): ?>
        <tr><td colspan="5"><div class="empty">回收站为空</div></td></tr>
<?php else: foreach ($items as $it): ?>
        <tr>
          <td><?= $it['is_dir'] ? '📁' : '📄' ?> <?= fm_e($it['name']) ?></td>
          <td class="mut hide-sm"><?= fm_e($it['root_rel']) ?></td>
          <td class="mut hide-sm"><?= $it['is_dir'] ? '—' : fm_e(fm_size($it['size'])) ?></td>
          <td class="mut hide-sm"><?= fm_e($it['deleted_at']) ?></td>
          <td><div class="acts">
            <form method="post" action="" style="display:inline"><input type="hidden" name="action" value="trashrestore"><input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>"><input type="hidden" name="id" value="<?= fm_e($it['id']) ?>"><button class="btn sm" type="submit">恢复</button></form>
            <form method="post" action="" style="display:inline"><input type="hidden" name="action" value="trashdelete"><input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>"><input type="hidden" name="id" value="<?= fm_e($it['id']) ?>"><button class="btn sm danger" type="button" onclick="fmConfirmForm(this.form,'彻底删除','彻底删除后不可恢复，确定吗？','彻底删除',true)">彻底删除</button></form>
          </div></td>
        </tr>
<?php endforeach; endif; ?>
      </tbody>
    </table>
  </div></div>
</div>
<?php
    fm_page_foot();
}

/* ---------- 页面：分享管理 ---------- */

function fm_render_shares() {
    fm_share_prune();
    $shares = fm_share_list();
    uasort($shares, function ($a, $b) { return (int)(isset($b['created']) ? $b['created'] : 0) - (int)(isset($a['created']) ? $a['created'] : 0); });
    $info = isset($_GET['info']) ? (string)$_GET['info'] : '';
    fm_page_head('分享管理', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">分享管理</span></div>
<?php if ($info !== '' && fm_share_valid_token($info) && isset($shares[$info])): $m = $shares[$info]; ?>
  <div class="panel" style="padding:14px 16px;margin-bottom:14px">
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
      <b>📌 <?= fm_e(isset($m['name']) ? (string)$m['name'] : '') ?></b>
      <span class="mut" style="font-size:12px">路径：<?= fm_e(isset($m['path']) ? (string)$m['path'] : '') ?></span>
      <a class="btn sm" style="margin-left:auto" href="?shares=1">收起详情</a>
    </div>
    <div class="meta" style="margin:0 0 8px">
      <span>查看：<?= (int)(isset($m['views']) ? $m['views'] : 0) ?> 次</span>
      <span>下载：<?= (int)(isset($m['downloads']) ? $m['downloads'] : 0) ?> 次<?= !empty($m['max_downloads']) ? ' / 上限 ' . (int)$m['max_downloads'] : '（不限）' ?></span>
      <span>最近访问：<?= !empty($m['last_access']) ? date('Y-m-d H:i:s', (int)$m['last_access']) : '暂无' ?></span>
      <span>有效期：<?= fm_e(fm_share_expire_label($m)) ?></span>
      <span>密码：<?= !empty($m['pass']) ? '有' : '无' ?></span>
    </div>
    <?php if (!empty($m['note'])): ?><div class="mut" style="font-size:12.5px;margin-bottom:8px">备注：<?= fm_e((string)$m['note']) ?></div><?php endif; ?>
    <div class="table-wrap"><table>
      <thead><tr><th style="width:160px">时间</th><th style="width:130px">IP</th><th style="width:100px">动作</th><th>详情</th></tr></thead>
      <tbody>
      <?php $lg = (isset($m['logs']) && is_array($m['logs'])) ? array_reverse($m['logs']) : array(); ?>
      <?php if (!$lg): ?><tr><td colspan="4"><div class="empty">暂无访问记录</div></td></tr><?php else: foreach ($lg as $le): ?>
        <tr><td class="mut"><?= fm_e(isset($le['t']) ? $le['t'] : '') ?></td><td class="mut"><?= fm_e(isset($le['ip']) ? $le['ip'] : '') ?></td><td><?= fm_e(isset($le['action']) ? $le['action'] : '') ?></td><td style="white-space:normal;word-break:break-all"><?= fm_e(isset($le['detail']) ? $le['detail'] : '') ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
<?php endif; ?>
  <div class="toolbar">
    <span class="mut" style="font-size:12px">共 <?= count($shares) ?> 个分享链接 · 可在文件列表中右键或“更多 → 分享”创建</span>
    <span class="spacer"></span>
    <form method="post" action="" id="fm-share-bulk" style="display:inline">
      <input type="hidden" name="action" value="delsharebatch">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    </form>
    <button class="btn sm danger" type="button" onclick="if(document.querySelectorAll('input.share-ck:checked').length===0){fmDialog({title:'提示',message:'请先勾选要取消的分享链接',hideCancel:true});}else{fmConfirmForm(document.getElementById('fm-share-bulk'),'批量取消分享','确定取消选中的分享链接吗？','批量取消',true);}">🗑 批量取消</button>
    <span style="display:inline-flex;gap:6px;align-items:center;font-size:12px" class="mut"><input type="checkbox" id="fm-share-selall" onclick="var c=this.checked;document.querySelectorAll('input.share-ck').forEach(function(x){x.checked=c;});">全选</span>
  </div>
  <div class="panel"><div class="table-wrap">
    <table>
      <thead><tr><th style="width:26px"></th><th>名称</th><th class="hide-sm">路径</th><th class="hide-sm">类型</th><th class="hide-sm">密码</th><th class="hide-sm">有效期</th><th class="hide-sm">访问 / 下载</th><th class="hide-sm">备注</th><th style="text-align:right">操作</th></tr></thead>
      <tbody>
<?php if (!$shares): ?>
        <tr><td colspan="9"><div class="empty">暂无分享链接</div></td></tr>
<?php else: foreach ($shares as $token => $m):
    $url = fm_share_abs_url($token);
?>
        <tr>
          <td><input type="checkbox" class="share-ck" name="tokens[]" value="<?= fm_e($token) ?>" form="fm-share-bulk"></td>
          <td><?= (isset($m['kind']) && $m['kind'] === 'dir') ? '📁' : '📄' ?> <?= fm_e(isset($m['name']) ? (string)$m['name'] : '') ?></td>
          <td class="mut hide-sm"><?= fm_e(isset($m['path']) ? (string)$m['path'] : '') ?></td>
          <td class="mut hide-sm"><?= (isset($m['kind']) && $m['kind'] === 'dir') ? '文件夹' : '文件' ?></td>
          <td class="mut hide-sm"><?= !empty($m['pass']) ? '有' : '无' ?></td>
          <td class="mut hide-sm"><?= fm_e(fm_share_expire_label($m)) ?></td>
          <td class="mut hide-sm"><?= (int)(isset($m['views']) ? $m['views'] : 0) ?> / <?= (int)(isset($m['downloads']) ? $m['downloads'] : 0) ?><?= !empty($m['max_downloads']) ? '（限 ' . (int)$m['max_downloads'] . '）' : '' ?></td>
          <td class="mut hide-sm" style="white-space:normal;max-width:180px"><?= fm_e(isset($m['note']) ? (string)$m['note'] : '') ?></td>
          <td><div class="acts">
            <button class="btn sm" type="button" data-copy="<?= fm_e($url) ?>" onclick="fmCopyText(this)">复制链接</button>
            <a class="btn sm" href="<?= fm_e($url) ?>" target="_blank" rel="noopener">打开</a>
            <a class="btn sm" href="?shares=1&info=<?= fm_e($token) ?>">详情</a>
            <form method="post" action="" style="display:inline">
              <input type="hidden" name="action" value="delshare">
              <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
              <input type="hidden" name="token" value="<?= fm_e($token) ?>">
              <button class="btn sm danger" type="button" onclick="fmConfirmForm(this.form,'取消分享','确定取消这个分享链接吗？','取消分享',true)">取消分享</button>
            </form>
          </div></td>
        </tr>
<?php endforeach; endif; ?>
      </tbody>
    </table>
  </div></div>
</div>
<?php
    fm_page_foot();
}

function fm_render_totp() {
    if (empty($_SESSION['fm_totp_pending']) || !is_array($_SESSION['fm_totp_pending'])) {
        fm_redirect(fm_self() . '?login=1');
    }
    $p = $_SESSION['fm_totp_pending'];
    if (time() > (int)$p['until']) {
        unset($_SESSION['fm_totp_pending']);
        fm_flash('两步验证已超时，请重新登录', 'err');
        fm_redirect(fm_self() . '?login=1');
    }
    fm_page_head('两步验证', null, 'auth-body');
    $__trustTtl = fm_totp_trust_ttl();
    ?>
<div class="auth-wrap"><div class="card">
  <h1>🔐 两步验证</h1>
  <p class="sub">请输入验证器里的 6 位动态验证码 · 账号：<?= fm_e($p['user']) ?></p>
  <?php if ($__trustTtl > 0): ?><p class="sub" style="font-size:12px">验证成功后，本浏览器将信任 <?= fm_e(fm_format_duration($__trustTtl)) ?>，期间无需再次验证。</p><?php endif; ?>
  <form method="post" action="<?= fm_e(fm_self()) ?>">
    <input type="hidden" name="action" value="totpverify">
    <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    <label for="fm-totp-code">6 位验证码</label>
    <input id="fm-totp-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus autocapitalize="off" spellcheck="false" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,6)" style="text-align:center;letter-spacing:6px;font-size:18px">
    <button class="btn primary" type="submit">验证并登录</button>
  </form>
  <a class="btn" href="<?= fm_e(fm_self()) ?>?login=1" style="margin-top:12px">← 返回登录</a>
</div></div>
<?php
    fm_page_foot();
}

function fm_render_backup() {
    $json = json_encode(fm_exportable_config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    fm_page_head('配置导入/导出', '');
    ?>
<div class="wrap">
  <div class="crumb"><a href="<?= fm_e(fm_self()) ?>">← 返回主页</a><span class="sep">/</span><span class="cur">配置导入 / 导出</span></div>
  <div class="flash warn" style="margin:0 0 12px">仅导出非敏感设置（用户名、游客模式、上传黑名单、文件屏蔽、闲置登出、根目录、文本扩展名、日志保留天数）；不包含密码哈希、sesskey、分享链接、文件夹加密和 TOTP 密钥。</div>
  <div class="panel" style="padding:14px 16px;margin-bottom:14px">
    <h2 style="margin:0 0 8px;font-size:15px">导出配置</h2>
    <textarea id="fm-export-json" class="editor" rows="10" readonly onclick="this.select()" style="min-height:0;height:220px;background:var(--panel2);border:1px solid var(--border);border-radius:8px;padding:10px"><?= fm_e($json) ?></textarea>
    <div class="toolbar" style="padding-bottom:0">
      <button class="btn" type="button" onclick="fmCopyText(document.getElementById('fm-export-json'),this)">复制 JSON</button>
      <a class="btn" href="?backup=1&amp;download=1">⬇ 下载 JSON</a>
    </div>
  </div>
  <div class="panel" style="padding:14px 16px">
    <h2 style="margin:0 0 8px;font-size:15px">导入配置</h2>
    <form method="post" action="">
      <input type="hidden" name="action" value="importconfig">
      <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
      <textarea name="data" class="editor" rows="10" placeholder="粘贴导出的 JSON 配置..." style="min-height:0;height:220px;border:1px solid var(--border);border-radius:8px;padding:10px"></textarea>
      <button class="btn primary" type="button" style="margin-top:10px" onclick="fmConfirmForm(this.form,'导入配置','确定导入并覆盖当前可导入设置吗？','导入')">导入配置</button>
    </form>
  </div>
</div>
<?php
    fm_page_foot();
}

function fm_render_manager($dir) {
    $abs = fm_abs($dir);
    $authed = fm_is_authed();
    /* 排序参数 */
    $sort = isset($_GET['sort']) ? (string)$_GET['sort'] : '';
    if (!in_array($sort, array('name','type','size','mtime'), true)) $sort = '';
    $ord  = (isset($_GET['o']) && $_GET['o'] === 'desc') ? 'desc' : 'asc';
    $qsSort = $sort !== '' ? '&sort=' . $sort . '&o=' . $ord : '';
    /* 递归搜索模式 */
    $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
    $isSearch = $q !== '';
    fm_page_head($dir === '' ? FM_TITLE : basename($dir), $dir);

    /* 面包屑 */
    echo '<div class="wrap"><div class="crumb"><a class="fm-dropdir" data-dir="" href="' . fm_e(fm_self()) . '">🏠 根目录</a>';
    if ($dir !== '') {
        $acc = '';
        $segs = explode('/', $dir);
        $last = count($segs) - 1;
        foreach ($segs as $i => $seg) {
            $acc = $acc === '' ? $seg : $acc . '/' . $seg;
            if ($i === $last) echo '<span class="sep">/</span><span class="cur">' . fm_e($seg) . '</span>';
            else echo '<span class="sep">/</span><a class="fm-dropdir" data-dir="' . fm_e($acc) . '" href="?dir=' . urlencode($acc) . '">' . fm_e($seg) . '</a>';
        }
    }
    echo '</div>';

    if (fm_root_invalid()) {
        echo '<div class="flash warn" style="margin:0 0 12px">⚠ 配置的根目录不存在或不可访问，已临时回退到管理器所在目录，请在「账号设置 → 根目录」中修正。</div>';
    }

    if (!is_dir($abs) && !$isSearch) {
        echo '<div class="panel"><div class="empty">目录不存在或不可访问<br><br><a class="btn primary" href="' . fm_e(fm_self()) . '">返回根目录</a></div></div>';
        echo '</div>';
        fm_page_foot();
        return;
    }

    /* 读取目录 / 递归搜索 */
    $items = array();
    $names = false;
    if ($isSearch) {
        /* 递归搜索当前目录树（受限额保护） */
        $names = true;
        $kw = mb_strtolower($q);
        $found = 0; $scanned = 0;
        $scan = function ($d, $rel, $depth) use (&$scan, &$items, &$found, &$scanned, $kw, $authed) {
            if ($found >= FM_SEARCH_LIMIT || $scanned > 20000 || $depth > 8) return;
            $list = @scandir($d);
            if (!is_array($list)) return;
            foreach ($list as $n) {
                if ($n === '.' || $n === '..') continue;
                if (++$scanned > 20000 || $found >= FM_SEARCH_LIMIT) return;
                if (FM_HIDE_CORE && fm_is_core($n) && $d === __DIR__) continue;
                if (fm_hide_match($n)) continue;
                $r = $rel === '' ? $n : $rel . '/' . $n;
                $p = $d . '/' . $n;
                $isD = is_dir($p);
                if (!$authed && $isD && fm_enc_is_locked_dir($r)) continue;   // 游客搜索跳过加密文件夹（不显示也不递归其内容）
                if (mb_stripos($n, $q) !== false || stripos($n, $q) !== false) {
                    $items[] = array('name' => $n, 'isdir' => $isD, 'size' => @filesize($p), 'mtime' => @filemtime($p), 'rel' => $r);
                    $found++;
                }
                if ($isD) $scan($p, $r, $depth + 1);
            }
        };
        $scan($abs, $dir, 0);
        $names = array('1');   /* 标记读取成功 */
    } elseif (is_dir($abs)) {
        $names = @scandir($abs);
        if (is_array($names)) {
            foreach ($names as $name) {
                if ($name === '.' || $name === '..') continue;
                if (FM_HIDE_CORE && fm_is_core($name)) continue;
                if (fm_hide_match($name)) continue;   // 自定义/默认屏蔽列表
                $path = $abs . '/' . $name;
                $items[] = array(
                    'name'  => $name,
                    'isdir' => is_dir($path),
                    'size'  => @filesize($path),
                    'mtime' => @filemtime($path),
                );
            }
            /* 排序 */
            usort($items, function ($a, $b) use ($sort, $ord) {
                if ($a['isdir'] !== $b['isdir']) return $a['isdir'] ? -1 : 1;
                $cmp = 0;
                if ($sort === 'size')      $cmp = $a['size'] - $b['size'];
                elseif ($sort === 'mtime') $cmp = $a['mtime'] - $b['mtime'];
                elseif ($sort === 'type')  $cmp = strnatcasecmp(fm_type_label(false, $a['name']), fm_type_label(false, $b['name']));
                else                       $cmp = strnatcasecmp($a['name'], $b['name']);
                if ($cmp === 0) $cmp = strnatcasecmp($a['name'], $b['name']);
                return $ord === 'desc' ? -$cmp : $cmp;
            });
        }
    }

    /* 自动展示当前目录的 README.md（存在且可渲染、游客可访问时） */
    $__readme = '';
    foreach (array('README.md', 'readme.md', 'Readme.md') as $__rn) {
        $__rel = $dir === '' ? $__rn : $dir . '/' . $__rn;
        if (is_file(fm_abs($__rel)) && filesize(fm_abs($__rel)) <= fm_max_text()
            && fm_enc_gate($__rel) === '' && !(!$authed && fm_is_hidden_path($__rel))) { $__readme = $__rel; break; }
    }
    $nDir = 0; $nFile = 0;
    foreach ($items as $it) { $it['isdir'] ? $nDir++ : $nFile++; }
    /* 排序列头链接 */
    $thLink = function ($key, $label) use ($dir, $sort, $ord, $isSearch, $q) {
        if ($isSearch) return fm_e($label);
        $nextO = ($sort === $key && $ord === 'asc') ? 'desc' : 'asc';
        $arrow = $sort === $key ? ($ord === 'asc' ? ' ▲' : ' ▼') : '';
        $url = '?dir=' . urlencode($dir) . '&sort=' . $key . '&o=' . $nextO;
        return '<a href="' . fm_e($url) . '">' . fm_e($label) . $arrow . '</a>';
    };
    ?>
<?php if ($dir !== ''): ?>
<div class="toolbar"><a class="btn" href="<?= fm_e(fm_back(fm_dirname_rel($dir))) ?>">⬅ 上一级</a></div>
<?php endif; ?>
<div class="toolbar">
  <form method="get" class="fbar" style="display:flex;gap:6px;flex:1;min-width:220px">
    <?php if ($dir !== ''): ?><input type="hidden" name="dir" value="<?= fm_e($dir) ?>"><?php endif; ?>
    <input type="text" id="fm-q" name="q" value="<?= fm_e($isSearch ? $q : '') ?>" placeholder="🔍 搜索" class="fbar-input" autocomplete="off">
    <button class="btn" type="submit" title="递归搜索子目录">搜索</button>
    <?php if ($isSearch): ?><a class="btn" href="<?= fm_e(fm_back($dir)) ?>">✕</a><?php endif; ?>
  </form>
</div>
<div id="fm-batchbar" class="batchbar" style="display:none">
  <span>已选 <b id="fm-batchcount">0</b> 项：</span>
  <button class="btn sm" type="button" onclick="fmBatchMove()">📦 批量移动</button>
  <button class="btn sm" type="button" onclick="fmBatchCopy()">📋 批量复制</button>
  <button class="btn sm" type="button" onclick="fmBatchShare()">🔗 批量分享</button>
  <button class="btn sm" type="button" onclick="fmBatchZip()">⬇ 打包下载</button>
  <button class="btn sm" type="button" onclick="fmBatchCompress()">🗜 压缩为 ZIP</button>
  <button class="btn sm danger" type="button" onclick="fmBatchDelete()">🗑 批量删除</button>
  <button class="btn sm" type="button" onclick="fmBatchClear()">取消选择</button>
</div>
<div class="panel"><div class="table-wrap">
<table id="fm-filetable">
<thead><tr>
  <?php if ($authed): ?><th style="width:26px"><input type="checkbox" id="fm-selall" onclick="fmSelAll(this)"></th><?php endif; ?>
  <th><?= $thLink('name', '名称') ?></th><th><?= $thLink('type', '类型') ?></th><th class="hide-sm"><?= $thLink('size', '大小') ?></th><th class="hide-sm"><?= $thLink('mtime', '修改时间') ?></th><th style="text-align:right">操作</th>
</tr></thead>
<tbody>
<?php if (empty($items)): ?>
<tr><td colspan="<?= $authed ? 6 : 5 ?>"><div class="empty"><?= $isSearch ? '未找到匹配「' . fm_e($q) . '」的项目' : '此目录为空' ?></div></td></tr>
<?php else: foreach ($items as $it):
    $rel  = isset($it['rel']) ? $it['rel'] : ($dir === '' ? $it['name'] : $dir . '/' . $it['name']);
    $link = $it['isdir'] ? '?dir=' . urlencode($rel) : '?view=' . urlencode($rel);
    $canEdit = $authed && !$it['isdir'] && fm_is_text($it['name']) && $it['size'] <= fm_max_text();
    $isZip  = !$it['isdir'] && fm_ext($it['name']) === 'zip' && $it['size'] <= 209715200;
    $isHtml = !$it['isdir'] && in_array(fm_ext($it['name']), array('html', 'htm'), true);
    $isEnc  = $it['isdir'] && fm_enc_is_locked_dir($rel);
    $isMd   = !$it['isdir'] && in_array(fm_ext($it['name']), array('md', 'markdown'), true) && $it['size'] <= fm_max_text();
?>
<tr data-name="<?= fm_e($it['name']) ?>" data-rel="<?= fm_e($rel) ?>" data-curdir="<?= fm_e($dir) ?>" data-isdir="<?= $it['isdir'] ? '1' : '0' ?>" data-canedit="<?= $canEdit ? '1' : '0' ?>" data-iszip="<?= $isZip ? '1' : '0' ?>" data-ishtml="<?= $isHtml ? '1' : '0' ?>"<?php if ($it['isdir']): ?> class="fm-dropdir" data-dir="<?= fm_e($rel) ?>"<?php endif; ?>>
  <?php if ($authed): ?><td><input type="checkbox" class="fm-ck" data-path="<?= fm_e($rel) ?>" onclick="fmBatchSync()"></td><?php endif; ?>
  <td><a class="fm-file" href="<?= fm_e($link) ?>"><?php if (fm_thumb_ok($it['isdir'], $it['name'], $it['size'])): ?><img class="thumb" loading="lazy" src="?raw=<?= urlencode($rel) ?>" alt=""><?php endif; ?><span><?= fm_icon($it['isdir'], $it['name']) ?></span><?= fm_e($it['name']) ?><?= $isEnc ? ' 🔒' : '' ?></a></td>
  <td class="mut"><?= fm_e(fm_type_label($it['isdir'], $it['name'])) ?></td>
  <td class="mut hide-sm"><?= $it['isdir'] ? '—' : fm_e(fm_size($it['size'])) ?></td>
  <td class="mut hide-sm"><?= $it['mtime'] ? date('Y-m-d H:i', $it['mtime']) : '—' ?></td>
  <td><div class="acts">
    <?php if ($authed): ?>
    <button class="btn sm btn-move" type="button" data-path="<?= fm_e($rel) ?>" data-name="<?= fm_e($it['name']) ?>" onclick='fmMove(<?= fm_js($dir) ?>, <?= fm_js($rel) ?>, <?= fm_js($it['name']) ?>)'>移动</button>
    <?php endif; ?>
    <?php if ($isHtml): ?><a class="btn sm" href="?raw=<?= urlencode($rel) ?>" target="_blank" rel="noopener" title="新标签页打开网页（沙箱隔离）">预览</a><?php endif; ?>
    <?php if ($isMd): ?><button class="btn sm md-toggle" type="button" data-path="<?= fm_e($rel) ?>" title="展开/收起 Markdown 预览" onclick='fmMdToggle(<?= fm_js($rel) ?>)'>📖</button><?php endif; ?>
    <?php if ($authed || !$it['isdir']): ?>
    <button class="btn sm" type="button" onclick='fmMore(event, <?= fm_js($dir) ?>, <?= fm_js($rel) ?>, <?= fm_js($it['name']) ?>, <?= fm_js($it['isdir']) ?>, <?= fm_js($canEdit) ?>, <?= fm_js($authed && $isZip) ?>, <?= fm_js($isHtml) ?>, <?= fm_js($authed) ?>)'>更多 ▾</button>
    <?php endif; ?>
  </div></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div></div>
<div class="summary">共 <?= count($items) ?> 项（文件夹 <?= $nDir ?> · 文件 <?= $nFile ?>）<?php if ($names === false): ?> · ⚠ 目录读取失败，请检查权限<?php endif; ?><?php if (!$authed): ?> · 🧐 游客只读模式，<a href="<?= fm_e(fm_self()) ?>?login=1">登录</a> · <a href="#" onclick="fmOpenSet('about');return false;">关于</a><?php endif; ?></div>
<div id="fm-md-view"></div>
<?php if ($__readme !== ''): ?><script>var FM_MD_INIT=<?= fm_js($__readme) ?>;</script><?php endif; ?>
</div>
<?php
    fm_page_foot();
}

/* ---------- 页面：查看文件 ---------- */

function fm_render_view($rel) {
    $abs = fm_abs($rel);
    if (!is_file($abs)) { fm_flash('文件不存在', 'err'); fm_redirect(); }
    $size   = @filesize($abs);
    $mtime  = @filemtime($abs);
    $parent = fm_dirname_rel($rel);
    $isImg  = fm_is_image($abs);
    $authed = fm_is_authed();
    $isMd   = in_array(fm_ext($abs), array('md', 'markdown'), true);
    $isHtml = in_array(fm_ext($abs), array('html', 'htm'), true);
    $isZip  = fm_ext($abs) === 'zip';
    $ext    = fm_ext($abs);
    $canEdit = $authed && fm_is_text($abs) && $size <= fm_max_text();
    $mdRender = $isMd && fm_is_text($abs) && $size <= fm_max_text();

    fm_page_head(($mdRender ? '预览 ' : '') . basename($abs), $parent);
    ?>
<div class="wrap">
  <div class="crumb">
    <a href="<?= fm_e(fm_back($parent)) ?>">⬅ 返回列表</a>
    <span class="sep">/</span><span class="cur"><?= fm_e(basename($abs)) ?></span>
  </div>
  <div class="meta">
    <span><?= fm_icon(false, $abs) ?> <?= fm_e($rel) ?></span>
    <span>大小：<?= fm_e(fm_size($size)) ?></span>
    <span>修改：<?= $mtime ? date('Y-m-d H:i', $mtime) : '—' ?></span>
  </div>
  <div class="toolbar">
    <?php if ($canEdit): ?><a class="btn primary" href="?edit=<?= urlencode($rel) ?>">✏️ 编辑此文件</a><?php endif; ?>
    <?php if ($isHtml): ?><a class="btn" href="?raw=<?= urlencode($rel) ?>" target="_blank" rel="noopener">🌐 新标签预览</a><?php endif; ?>
    <?php if ($isZip && $authed && class_exists('ZipArchive')): ?><button class="btn" type="button" onclick='fmExtract(<?= fm_js($parent) ?>, <?= fm_js($rel) ?>, <?= fm_js(basename($abs)) ?>)'>🗜 解压</button><?php endif; ?>
    <a class="btn" href="?dl=<?= urlencode($rel) ?>">⬇ 下载</a>
  </div>

<?php if ($isImg): ?>
  <div class="img-view-tools">
    <button class="btn sm" type="button" onclick="fmImgZoom(-0.2)">－ 缩小</button>
    <button class="btn sm" type="button" onclick="fmImgZoom(0.2)">＋ 放大</button>
    <button class="btn sm" type="button" onclick="fmImgRotate(-90)">↺ 左转</button>
    <button class="btn sm" type="button" onclick="fmImgRotate(90)">↻ 右转</button>
    <button class="btn sm" type="button" onclick="fmImgReset()">重置</button>
    <span class="mut" id="fm-img-zoom-label" style="font-size:12px">100% · 0°</span>
  </div>
  <div class="panel imgbox"><img id="fm-view-img" src="?raw=<?= urlencode($rel) ?>" alt="<?= fm_e(basename($abs)) ?>"></div>
<?php elseif (in_array(fm_ext($abs), array('mp4','webm'), true) && $size <= 209715200): ?>
  <div class="panel" style="padding:14px;text-align:center"><video controls preload="metadata" style="max-width:100%;max-height:70vh;border-radius:8px" src="?raw=<?= urlencode($rel) ?>"></video></div>
<?php elseif (in_array(fm_ext($abs), array('mp3','wav','ogg','flac'), true) && $size <= 104857600): ?>
  <div class="panel" style="padding:18px"><audio controls style="width:100%" src="?raw=<?= urlencode($rel) ?>"></audio></div>
<?php elseif (fm_ext($abs) === 'pdf' && $size <= 52428800): ?>
  <div class="panel" style="padding:6px"><iframe src="?raw=<?= urlencode($rel) ?>" style="width:100%;height:72vh;border:none;border-radius:8px"></iframe></div>
<?php elseif ($isZip && class_exists('ZipArchive')):
    $zip = new ZipArchive();
    $zOpen = $zip->open($abs);
    $zEntries = array();
    if ($zOpen === true) {
        $zTotalU = 0; $zEnc = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            if (is_array($st)) { $zEntries[] = $st; $zTotalU += isset($st['size']) ? $st['size'] : 0; }
        }
        /* 加密探测：读第一个文件条目，加密包无密码时读取失败 */
        foreach ($zEntries as $st) {
            if (substr($st['name'], -1) === '/') continue;
            $fp = $zip->getStream($st['name']);
            if ($fp === false) { $zEnc = true; } else { fclose($fp); }
            break;
        }
        $zip->close();
    }
    if ($zOpen === true): ?>
  <div class="panel">
  <div class="mut" style="padding:10px 14px;border-bottom:1px solid var(--border)">压缩包内容：共 <?= count($zEntries) ?> 项，解压后约 <?= fm_e(fm_size($zTotalU)) ?><?= $zEnc ? ' · <b style="color:var(--warn)">🔒 已加密（解压时需输入密码）</b>' : '' ?><?php if (count($zEntries) > 500): ?>（仅显示前 500 项）<?php endif; ?></div>
  <table style="width:100%;border-collapse:collapse">
  <thead><tr><th style="text-align:left;padding:8px 14px;background:var(--panel2)">文件名</th><th style="text-align:left;padding:8px 14px;background:var(--panel2)">原始大小</th><th style="text-align:left;padding:8px 14px;background:var(--panel2)">修改时间</th></tr></thead>
  <tbody>
  <?php $zi = 0; foreach ($zEntries as $st): $zi++; if ($zi > 500) break; ?>
  <tr>
    <td style="white-space:normal;word-break:break-all"><?= substr($st['name'], -1) === '/' ? '📁' : '📄' ?> <?= fm_e($st['name']) ?></td>
    <td class="mut"><?= fm_e(fm_size(isset($st['size']) ? $st['size'] : 0)) ?></td>
    <td class="mut hide-sm"><?= !empty($st['mtime']) ? date('Y-m-d H:i', $st['mtime']) : '—' ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!count($zEntries)): ?><tr><td colspan="3"><div class="empty">压缩包为空</div></td></tr><?php endif; ?>
  </tbody>
  </table>
  </div>
<?php else: ?>
  <div class="panel"><div class="empty">无法打开压缩包（可能已损坏或加密）<br><br><a class="btn primary" href="?dl=<?= urlencode($rel) ?>">⬇ 下载查看</a></div></div>
<?php endif; ?>
<?php elseif ($mdRender):
    $content = @file_get_contents($abs);
    if ($content !== false && strpos($content, "\0") === false): ?>
  <div class="panel md-body"><?= fm_markdown($content) ?></div>
<?php else: ?>
  <div class="panel"><div class="empty">文件读取失败或为二进制文件<br><br><a class="btn primary" href="?dl=<?= urlencode($rel) ?>">⬇ 下载查看</a></div></div>
<?php endif; ?>
<?php else:
    $content = $size <= fm_max_text() ? @file_get_contents($abs) : false;
    if ($content === false || strpos($content, "\0") !== false): ?>
  <div class="panel"><div class="empty">
    该文件为二进制文件或超过 <?= fm_e(fm_size(fm_max_text())) ?>，无法在线预览<br><br>
    <a class="btn primary" href="?dl=<?= urlencode($rel) ?>">⬇ 下载查看</a>
  </div></div>
<?php else: ?>
  <div class="panel codebox"><pre><code><?= fm_highlight($content, fm_hl_cat($ext)) ?></code></pre></div>
<?php endif; endif; ?>
</div>
<?php
    fm_page_foot();
}

/* ---------- 页面：编辑文件 ---------- */

function fm_render_edit($rel) {
    $abs = fm_abs($rel);
    if (!is_file($abs)) { fm_flash('文件不存在', 'err'); fm_redirect(); }
    if (!fm_is_text($abs) || filesize($abs) > fm_max_text()) {
        fm_flash('该文件无法在线编辑（非文本或超过大小限制）', 'err');
        fm_redirect(fm_self() . '?view=' . urlencode($rel));
    }
    $content = @file_get_contents($abs);
    if ($content === false) { fm_flash('读取文件失败', 'err'); fm_redirect(fm_self() . '?view=' . urlencode($rel)); }
    $origEncoding = 'UTF-8';
    if (function_exists('mb_check_encoding') && function_exists('mb_convert_encoding') && !mb_check_encoding($content, 'UTF-8')) {
        $conv = @mb_convert_encoding($content, 'UTF-8', 'GB18030');
        if ($conv !== false && mb_check_encoding($conv, 'UTF-8')) { $content = $conv; $origEncoding = 'GBK'; }
    }
    $parent = fm_dirname_rel($rel);
    $core = in_array(basename($abs), array('index.php', 'fm_config.php'), true);

    fm_page_head('编辑 ' . basename($abs), $parent);
    /* CodeMirror（CDN 加载，失败自动回退纯文本编辑器） */
    $cmMode = array(
        'php' => 'application/x-httpd-php', 'phtml' => 'application/x-httpd-php',
        'html' => 'htmlmixed', 'htm' => 'htmlmixed', 'xml' => 'xml', 'svg' => 'xml',
        'css' => 'css', 'scss' => 'css', 'less' => 'css',
        'js' => 'javascript', 'mjs' => 'javascript', 'cjs' => 'javascript', 'json' => array('name', 'javascript'),
        'md' => 'markdown', 'markdown' => 'markdown',
        'py' => 'python', 'rb' => 'ruby', 'sh' => 'shell', 'bash' => 'shell', 'sql' => 'sql',
        'c' => 'text/x-csrc', 'h' => 'text/x-csrc', 'cpp' => 'text/x-c++src', 'hpp' => 'text/x-c++src',
        'java' => 'text/x-java', 'cs' => 'text/x-csharp', 'go' => 'go', 'yml' => 'yaml', 'yaml' => 'yaml',
    );
    $ext = fm_ext($abs);
    $cmModeV = isset($cmMode[$ext]) ? $cmMode[$ext] : 'text/plain';
    $cmModeJs = is_array($cmModeV) ? 'javascript' : $cmModeV;
    $cmLoaded = $cmModeV !== 'text/plain';
    ?>
<?php if ($cmLoaded): ?>
<script>
var CM_BASES=[];
<?php if (is_file(__DIR__ . '/assets/cm/codemirror.min.js')): ?>CM_BASES.push('<?= fm_e(fm_self()) ?>assets/cm');<?php endif; ?>
CM_BASES.push('https://cdn.bootcdn.net/ajax/libs/codemirror/5.65.16','https://cdn.jsdelivr.net/npm/codemirror@5.65.16','https://cdn.staticfile.org/codemirror/5.65.16');
var FM_CM_MODE=<?= json_encode($cmModeJs) ?>;
</script>
<?php endif; ?>
<script src="<?= fm_e(fm_self()) ?>js/editor.js?v=<?= (int)@filemtime(__DIR__ . '/js/editor.js') ?>"></script>
<div class="wrap">
  <div class="crumb">
    <a href="?view=<?= urlencode($rel) ?>">⬅ 返回查看</a>
    <span class="sep">/</span><span class="cur">编辑：<?= fm_e($rel) ?></span>
  </div>
  <?php if ($core): ?>
  <div class="flash warn">⚠ 你正在编辑文件管理器自身的核心文件，改错可能导致无法访问，请谨慎操作！</div>
  <?php endif; ?>
  <form method="post" action="<?= fm_e(fm_self()) ?>" id="fm-edit-form">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="csrf" value="<?= fm_e(fm_csrf_token()) ?>">
    <input type="hidden" name="path" value="<?= fm_e($rel) ?>">
    <div class="fm-editor-tools">
      <input type="text" id="fm-find" placeholder="查找" autocomplete="off">
      <input type="text" id="fm-replace" placeholder="替换为" autocomplete="off">
      <label class="fm-case" title="区分大小写"><input type="checkbox" id="fm-find-case"><span>Aa</span></label>
      <button class="btn sm" type="button" onclick="fmEdFind(1)">查找下一个</button>
      <button class="btn sm" type="button" onclick="fmEdReplace()">替换</button>
      <button class="btn sm" type="button" onclick="fmEdReplaceAll()">全部替换</button>
      <span class="mut" id="fm-ed-msg" style="font-size:12px;margin-left:auto"></span>
    </div>
    <div class="panel" style="margin-top:12px">
      <textarea id="fm-editor" class="editor" name="content" spellcheck="false"><?= fm_e($content) ?></textarea>
      <div class="savebar">
        <button class="btn primary" type="submit">💾 保存修改</button>
        <a class="btn" href="<?= fm_e(fm_back($parent)) ?>">取消返回</a>
        <label for="fm-ed-enc" class="mut" style="font-size:12px;margin:0;display:inline-flex;align-items:center;gap:6px">编码
          <select id="fm-ed-enc" name="encoding" class="conflict-sel" aria-label="文件编码" style="width:auto;padding:4px 8px">
            <option value="UTF-8"<?= $origEncoding === 'UTF-8' ? ' selected' : '' ?>>UTF-8</option>
            <option value="GBK"<?= $origEncoding === 'GBK' ? ' selected' : '' ?>>GBK / GB18030</option>
          </select>
        </label>
        <span class="mut" style="font-size:12px">Ctrl+S 保存 · 上限 <?= fm_e(fm_size(fm_max_text())) ?></span>
      </div>
    </div>
  </form>
</div>
<?php
    fm_page_foot();
}

/* ============================================================
 *  主流程
 * ========================================================== */

$cfg    = fm_config();
$authed = fm_is_authed();   // 统一走令牌校验，避免半登录状态

/* 不活动自动退出（服务端强制执行；游客模式开启时回到只读浏览页） */
if ($authed) {
    $last = isset($_SESSION['fm_last']) ? (int)$_SESSION['fm_last'] : time();
    if (fm_idle_timeout() > 0 && time() - $last > fm_idle_timeout()) {
        $_SESSION = array();
        session_destroy();
        fm_redirect(fm_guest_allowed() ? fm_self() : fm_self() . '?login=1');
    }
    $_SESSION['fm_last'] = time();
}

/* ---------------- POST 请求 ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    /* 初始化设置密码 */
    if ($action === 'setup') {
        if ($cfg !== null) fm_redirect();   // 已初始化则禁止重复设置
        fm_verify_csrf();                    // 初始化也校验 CSRF
        $u  = fm_safe_username(isset($_POST['username']) ? (string)$_POST['username'] : '');
        $p1 = isset($_POST['password'])  ? (string)$_POST['password']  : '';
        $p2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
        if ($u === '')       { fm_flash('用户名需 2-32 个字符', 'err'); fm_redirect(); }
        if (strlen($p1) < 6)  { fm_flash('密码长度至少 6 位', 'err'); fm_redirect(); }
        if ($p1 !== $p2)      { fm_flash('两次输入的密码不一致', 'err'); fm_redirect(); }
        /* 配置文件仍在（仅删 hash 行触发的重新初始化）：保留其余全部配置，且保持 user/hash/created 在前的键序 */
        $keep = array();
        if (is_file(FM_CONFIG)) { $d = @include FM_CONFIG; if (is_array($d)) $keep = $d; }
        $newCfg = array(
            'user' => $u,
            'hash' => password_hash($p1, PASSWORD_DEFAULT),
            'created' => empty($keep['created']) ? time() : $keep['created'],
            'sesskey' => bin2hex(random_bytes(16)),
        );
        foreach ($keep as $k => $v) { if (!isset($newCfg[$k])) $newCfg[$k] = $v; }
        if (!fm_save_config($newCfg)) {
            fm_flash('无法写入配置文件 fm_config.php，请检查目录写权限', 'err');
            fm_redirect();
        }
        session_regenerate_id(true);
        $_SESSION['fm_auth'] = true;
        $_SESSION['fm_user'] = $u;
        $_SESSION['fm_skey'] = $newCfg['sesskey'];
        fm_flash('管理密码设置成功，欢迎使用！');
        fm_redirect();
    }

    /* 登录 */
    if ($action === 'login') {
        $cfg = fm_config();
        if ($cfg === null) fm_redirect();
        if (fm_login_lock(false) === -1) {
            usleep(100000);
            fm_log('登录被锁定', '账号：' . (isset($_POST['username']) ? (string)$_POST['username'] : ''));
            fm_flash('失败次数过多，登录已临时锁定，请稍后再试', 'err');
            fm_redirect(fm_self() . '?login=1');
        }
        $id  = trim(isset($_POST['username']) ? (string)$_POST['username'] : '');   // 邮箱或用户名
        $p   = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $cfgUser    = !empty($cfg['user']) ? (string)$cfg['user'] : 'admin';   // 兼容旧配置：无用户名时默认 admin
        $boundEmail = fm_bound_email();
        /* 已绑定邮箱：仅接受 邮箱+密码；未绑定：用户名+密码 */
        $idOk = $boundEmail !== ''
            ? ($id !== '' && hash_equals(strtolower($boundEmail), strtolower($id)))
            : ($id !== '' && hash_equals($cfgUser, $id));
        if ($idOk && password_verify($p, $cfg['hash'])) {
            fm_login_clear();
            if (fm_totp_enabled()) {
                if (fm_totp_trust_expiry() > time()) {
                    session_regenerate_id(true);
                    $_SESSION['fm_auth'] = true;
                    $_SESSION['fm_user'] = $cfgUser;
                    $_SESSION['fm_skey'] = fm_sesskey();
                    fm_log('登录成功', '用户：' . $cfgUser . '（信任设备免验证）');
                    fm_redirect();
                }
                session_regenerate_id(true);
                $_SESSION['fm_totp_pending'] = array('user' => $cfgUser, 'until' => time() + 300);
                fm_redirect(fm_self() . '?totp=1');
            }
            session_regenerate_id(true);
            $_SESSION['fm_auth'] = true;
            $_SESSION['fm_user'] = $cfgUser;
            $_SESSION['fm_skey'] = fm_sesskey();
            fm_log('登录成功', '用户：' . $cfgUser);
            fm_redirect();
        }
        $fails = fm_login_lock(true);   // 按 IP 记录一次失败（超过 5 次临时锁定）
        @fm_log('登录失败', '账号：' . $id . '（当前 IP 已连续失败[' . (int)$fails . ']次）');
        usleep(150000);   // 延迟响应，增加暴力破解成本
        fm_flash('用户名或密码错误', 'err');
        fm_redirect(fm_self() . '?login=1');
    }


    /* 文件夹解锁：游客也需提交，所以排在登录闸门之前（仍校验 CSRF） */
    if ($action === 'unlock') {
        fm_verify_csrf();
        fm_handle_unlock();
        exit;
    }

    /* 分享访问密码校验（游客可提交） */
    if ($action === 'sharepass') {
        fm_handle_sharepass();
        exit;
    }

    /* 两步验证登录 */
    if ($action === 'totpverify') {
        fm_verify_csrf();
        if (empty($_SESSION['fm_totp_pending']) || !is_array($_SESSION['fm_totp_pending'])) {
            fm_flash('请先输入账号密码', 'warn'); fm_redirect(fm_self() . '?login=1');
        }
        $pend = $_SESSION['fm_totp_pending'];
        if (time() > (int)$pend['until']) {
            unset($_SESSION['fm_totp_pending']);
            fm_flash('两步验证已超时，请重新登录', 'err'); fm_redirect(fm_self() . '?login=1');
        }
        if (fm_login_lock(false) === -1) {
            usleep(100000);
            fm_flash('失败次数过多，已临时锁定，请稍后再试', 'err');
            fm_redirect(fm_self() . '?totp=1');
        }
        $cfgT = fm_config();
        $codeT = isset($_POST['code']) ? (string)$_POST['code'] : '';
        if (empty($cfgT['totp_secret']) || !fm_totp_verify($cfgT['totp_secret'], $codeT)) {
            $fails = fm_login_lock(true);
            fm_log('两步验证失败', '账号：' . $pend['user'] . '（当前 IP 已连续失败[' . (int)$fails . ']次）');
            usleep(150000);
            fm_flash('验证码不正确', 'err');
            fm_redirect(fm_self() . '?totp=1');
        }
        fm_login_clear();
        unset($_SESSION['fm_totp_pending']);
        session_regenerate_id(true);
        $_SESSION['fm_auth'] = true;
        $_SESSION['fm_user'] = $pend['user'];
        $_SESSION['fm_skey'] = fm_sesskey();
        fm_totp_trust_set();
        fm_log('登录成功', '用户：' . $pend['user'] . '（两步验证）');
        fm_redirect();
    }

    /* 其余写操作：必须已登录且 CSRF 校验通过 */
    if (!$authed) fm_redirect();
    fm_verify_csrf();

    switch ($action) {
        case 'logout': $_SESSION = array(); @session_destroy(); fm_redirect(); break;
        case 'upload': fm_handle_upload(); break;
        case 'uploadchunk': fm_handle_upload_chunk(); break;
        case 'checkname': fm_handle_checkname(); break;
        case 'mkdir':  fm_handle_mkdir();  break;
        case 'delete': fm_handle_delete(); break;
        case 'rename': fm_handle_rename(); break;
        case 'move':   fm_handle_move();   break;
        case 'changeroot': fm_handle_changeroot(); break;
        case 'changeset': fm_handle_changeset(); break;
        case 'changeemail': fm_handle_changeemail(); break;
        case 'changeguest': fm_handle_changeguest(); break;
        case 'changehide': fm_handle_changehide(); break;
        case 'changeenc': fm_handle_changeenc(); break;
        case 'changeidle': fm_handle_changeidle(); break;
        case 'newfile': fm_handle_newfile(); break;
        case 'copy':   fm_handle_copy();   break;
        case 'batchdelete': fm_handle_batchdelete(); break;
        case 'batchmove': fm_handle_batchmove(); break;
        case 'batchcopy': fm_handle_batchcopy(); break;
        case 'delsharebatch': fm_handle_delsharebatch(); break;
        case 'totpstart': fm_handle_totpstart(); break;
        case 'totpconfirm': fm_handle_totpconfirm(); break;
        case 'totpdisable': fm_handle_totpdisable(); break;
        case 'totpcancel': fm_handle_totpcancel(); break;
        case 'totptrust': fm_handle_totptrust(); break;
        case 'setlogretention': fm_handle_setlogretention(); break;
        case 'importconfig': fm_handle_importconfig(); break;
        case 'zipdl':  fm_handle_zipdl();  break;
        case 'compress': fm_handle_compress(); break;
        case 'extract': fm_handle_extract(); break;
        case 'extractcheck': fm_handle_extractcheck(); break;
        case 'fetchassets': fm_handle_fetchassets(); break;
        case 'fileinfo': fm_handle_fileinfo(); break;
        case 'filehash': fm_handle_filehash(); break;
        case 'sharecreate': fm_handle_sharecreate(); break;
        case 'delshare': fm_handle_delshare(); break;
        case 'trashrestore': fm_handle_trashrestore(); break;
        case 'trashdelete': fm_handle_trashdelete(); break;
        case 'trashempty': fm_handle_trashempty(); break;
        case 'clearlog': @unlink(fm_log_file()); @unlink(__DIR__ . '/.fm_log.jsonl'); fm_flash('操作日志已清空'); fm_redirect(fm_self() . '?logs=1'); break;
        case 'save':   fm_handle_save();   break;
        case 'changepass': fm_handle_changepass(); break;
        case 'changeuser': fm_handle_changeuser(); break;
        default:
            fm_flash('未知操作', 'err');
            fm_redirect(isset($_POST['dir']) ? fm_back((string)$_POST['dir']) : null);
    }
    exit;   // 各处理器内部均已重定向
}

/* ---------------- GET 请求 ---------------- */

/* 站点图标（带版本号，便于刷新浏览器缓存） */
if (isset($_GET['favicon'])) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=31536000, immutable');
    echo fm_favicon_svg();
    exit;
}

/* 未初始化 → 设置密码 */
if ($cfg === null) { fm_render_setup(); exit; }

/* 分享链接访问（公开，无需登录） */
if (isset($_GET['share'])) { fm_serve_share((string)$_GET['share']); exit; }

/* 两步验证页面 */
if (isset($_GET['totp'])) { fm_render_totp(); exit; }

/* 退出登录（改为 POST + CSRF，防被内联图片等跨站触发） */


/* 操作日志 / 磁盘占用 / 服务器信息（仅管理员；info 用 Throwable 兜底防 500） */
if (isset($_GET['logs']))  { if (!$authed) fm_redirect(fm_self() . '?login=1'); fm_render_logs();  exit; }
if (isset($_GET['backup'])) {
    if (!$authed) fm_redirect(fm_self() . '?login=1');
    if (isset($_GET['download'])) {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="fm_config_' . date('Ymd_His') . '.json"');
        echo json_encode(fm_exportable_config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    fm_render_backup(); exit;
}
if (isset($_GET['trash'])) { if (!$authed) fm_redirect(fm_self() . '?login=1'); fm_render_trash(); exit; }
if (isset($_GET['shares'])) { if (!$authed) fm_redirect(fm_self() . '?login=1'); fm_render_shares(); exit; }
if (isset($_GET['disk']))  { if (!$authed) fm_redirect(fm_self() . '?login=1'); fm_render_disk();  exit; }
if (isset($_GET['info']))  {
    if (!$authed) fm_redirect(fm_self() . '?login=1');
    try { fm_render_info(); } catch (Throwable $e) {
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>服务器信息</title></head><body style="font-family:sans-serif;padding:24px"><h2>无法获取完整服务器信息</h2><p>主机可能禁用了磁盘空间查询等系统函数，此功能在当前主机不可用。</p></body></html>';
    }
    exit;
}

/* 游客（未登录）：游客模式关闭时一律要求登录；开启时只读（可浏览/查看/下载），写操作页跳登录 */
if (!$authed) {
    if (isset($_GET['login'])) { fm_render_login(); exit; }
    if (!fm_guest_allowed())   { fm_render_login(); exit; }
    if (isset($_GET['edit']))  { fm_flash('请先登录后再进行此操作', 'warn'); fm_redirect(fm_self() . '?login=1'); }
}

/* 文件夹解锁页（游客输入访问密码；管理员不会到这） */
if (isset($_GET['unlock'])) {
    $rel = fm_sanitize((string)$_GET['unlock']);
    if ($rel === '' || !fm_enc_is_locked_dir($rel)) fm_redirect();
    if (fm_enc_unlocked($rel)) {
        $to = fm_sanitize(isset($_GET['to']) ? (string)$_GET['to'] : '');
        $dest = ($to !== '' && ($to === $rel || strpos($to . '/', $rel . '/') === 0)) ? $to : $rel;
        fm_redirect(is_dir(fm_abs($dest)) ? fm_back($dest) : fm_self() . '?view=' . urlencode($dest));
    }
    fm_render_unlock($rel);
    exit;
}

/* 下载文件（游客可用，核心文件除外） */
if (isset($_GET['dl'])) {
    $rel = fm_sanitize((string)$_GET['dl']);
    $abs = fm_abs($rel);
    if (!is_file($abs)) { fm_flash('文件不存在', 'err'); fm_redirect(); }
    if (!$authed && (fm_is_core(basename($abs)) || fm_is_hidden_path($rel))) { fm_flash('请先登录后再下载此文件', 'warn'); fm_redirect(fm_self() . '?login=1'); }
    fm_enc_require($rel);   // 加密文件夹：游客未解锁则跳解锁页
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"download\"; filename*=UTF-8''" . rawurlencode(basename($abs)));
    header('Content-Length: ' . filesize($abs));
    header('Cache-Control: no-store');
    readfile($abs);
    exit;
}

/** 抓取远程内容：file_get_contents 优先，curl 兑底 */
function fm_fetch_url($url) {
    $ctx = stream_context_create(array('http' => array('timeout' => 20, 'header' => "User-Agent: Mozilla/5.0\r\nAccept: */*\r\n")));
    $d = @file_get_contents($url, false, $ctx);
    if (is_string($d) && $d !== '') return $d;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0',
        ));
        $d = curl_exec($ch);
        curl_close($ch);
        if (is_string($d) && $d !== '') return $d;
    }
    return false;
}

/** 渲染资源本地化下载计划：本地相对路径 => 候选远程 URL 数组（多源依次尝试） */
function fm_fetch_plan() {
    $cmBases = array(
        'https://cdn.bootcdn.net/ajax/libs/codemirror/5.65.16/',
        'https://cdn.jsdelivr.net/npm/codemirror@5.65.16/',
        'https://cdn.staticfile.org/codemirror/5.65.16/',
    );
    $plan = array(
        'assets/cm/codemirror.min.css' => array(),
        'assets/cm/codemirror.min.js'  => array(),
    );
    foreach ($cmBases as $b) {
        $plan['assets/cm/codemirror.min.css'][] = $b . 'codemirror.min.css';
        $plan['assets/cm/codemirror.min.js'][]  = $b . 'codemirror.min.js';
    }
    foreach (array('xml','javascript','css','htmlmixed','clike','php','markdown','yaml','shell','python','ruby','go') as $m) {
        $k = 'assets/cm/mode/' . $m . '/' . $m . '.min.js';
        $plan[$k] = array();
        foreach ($cmBases as $b) $plan[$k][] = $b . 'mode/' . $m . '/' . $m . '.min.js';
    }
    return $plan;
}

/** HTML 预览的 <base> 地址：让 HTML 内的相对引用（css/js）指向正确目录 */
function fm_html_base($rel) {
    $dir = fm_dirname_rel($rel);
    if (fm_root() === __DIR__) {
        /* 根目录即管理器目录：相对引用走原始静态路径 */
        return fm_self() . ($dir !== '' ? fm_rel_link($dir) . '/' : '');
    }
    /* 自定义根目录：走 PATH_INFO 流式通道 */
    $sn = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/index.php';
    return $sn . '/raw/' . ($dir !== '' ? fm_rel_link($dir) . '/' : '');
}

/** 内联输出文件（自动为 html/htm 注入 <base> 修正相对引用） */
function fm_serve_raw($abs, $rel) {
    $known = array(
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'cur' => 'image/x-icon',
        'avif' => 'image/avif', 'svg' => 'image/svg+xml',
        'pdf' => 'application/pdf', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'flac' => 'audio/flac', 'm4a' => 'audio/mp4',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'mkv' => 'video/x-matroska',
        'txt' => 'text/plain', 'css' => 'text/css', 'html' => 'text/html', 'htm' => 'text/html',
        'json' => 'application/json', 'xml' => 'text/xml', 'md' => 'text/markdown',
    );
    $ext = fm_ext($abs);
    header('Content-Type: ' . (isset($known[$ext]) ? $known[$ext] : 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    if ($ext === 'html' || $ext === 'htm' || $ext === 'svg') {
        header('Content-Security-Policy: sandbox allow-scripts');   // 沙箱化预览，隔离站点 Cookie/存储
    }
    if ($ext === 'html' || $ext === 'htm') {
        /* 注入 <base>，修正 HTML 内相对引用的解析目录 */
        $html = (string)@file_get_contents($abs);
        $b = '<base href="' . fm_e(fm_html_base($rel)) . '">';
        if (preg_match('/<head[^>]*>/i', $html)) $html = preg_replace('/<head[^>]*>/i', '<head>' . $b, $html, 1);
        else $html = $b . $html;
        header('Content-Length: ' . strlen($html));
        echo $html;
    } else {
        header('Content-Length: ' . filesize($abs));
        readfile($abs);
    }
}

/* PATH_INFO 内联通道：/index.php/raw/<相对路径>（供 HTML 预览的相对引用回源） */
if (isset($_SERVER['PATH_INFO']) && strpos($_SERVER['PATH_INFO'], '/raw/') === 0) {
    $rel = fm_sanitize(substr($_SERVER['PATH_INFO'], 5));
    $abs = fm_abs($rel);
    if (!is_file($abs)) { http_response_code(404); echo 'Not Found'; exit; }
    if (!$authed && (fm_is_core(basename($abs)) || fm_is_hidden_path($rel) || fm_enc_gate($rel) !== '')) { http_response_code(403); echo 'Forbidden'; exit; }
    fm_serve_raw($abs, $rel);
    exit;
}

/* 内联输出文件内容（图片/网页预览等，不受根目录位置限制） */
if (isset($_GET['raw'])) {
    $rel = fm_sanitize((string)$_GET['raw']);
    $abs = fm_abs($rel);
    if (!is_file($abs)) { fm_flash('文件不存在', 'err'); fm_redirect(fm_self()); }
    if (!$authed && (fm_is_core(basename($abs)) || fm_is_hidden_path($rel))) { fm_flash('请先登录后再查看此文件', 'warn'); fm_redirect(fm_self() . '?login=1'); }
    fm_enc_require($rel);   // 加密文件夹：游客未解锁则跳解锁页
    fm_serve_raw($abs, $rel);
    exit;
}

/* Markdown 列表内联渲染片段（?md=，复用 fm_markdown，游客可用，受加密/屏蔽闸门） */
if (isset($_GET['md'])) {
    $rel = fm_sanitize((string)$_GET['md']);
    $abs = fm_abs($rel);
    header('Content-Type: text/html; charset=utf-8');
    $ok = $rel !== '' && is_file($abs) && in_array(fm_ext($abs), array('md', 'markdown'), true) && filesize($abs) <= fm_max_text();
    if ($ok && !$authed && (fm_is_core(basename($abs)) || fm_is_hidden_path($rel))) $ok = false;
    if ($ok && fm_enc_gate($rel) !== '') $ok = false;
    if (!$ok) { http_response_code(404); echo '无法渲染'; exit; }
    $c = @file_get_contents($abs);
    if ($c === false || strpos($c, "\0") !== false) { http_response_code(404); echo '读取失败'; exit; }
    echo fm_markdown($c);
    exit;
}

/* 查看文件 */
if (isset($_GET['view'])) {
    $rel = fm_sanitize((string)$_GET['view']);
    if ($rel !== '' && is_dir(fm_abs($rel))) fm_redirect(fm_self() . '?dir=' . urlencode($rel));
    $vAbs = fm_abs($rel);
    if (!$authed && is_file($vAbs) && (fm_is_core(basename($vAbs)) || fm_is_hidden_path($rel))) {
        fm_flash('请先登录后再查看此文件', 'warn');
        fm_redirect(fm_self() . '?login=1');
    }
    fm_enc_require($rel);   // 加密文件夹：游客未解锁则跳解锁页
    fm_render_view($rel);
    exit;
}

/* 编辑文件（登录后功能，游客不可用） */
if (isset($_GET['edit'])) {
    if (!$authed) {
        fm_flash('请先登录后再编辑文件', 'warn');
        fm_redirect(fm_self() . '?login=1');
    }
    $rel = fm_sanitize((string)$_GET['edit']);
    if ($rel === '') fm_redirect();
    fm_render_edit($rel);
    exit;
}

/* 默认：文件列表（游客不能浏览被屏蔽的文件夹） */
$_dir = fm_sanitize(isset($_GET['dir']) ? (string)$_GET['dir'] : '');
if (!$authed && $_dir !== '' && fm_is_hidden_path($_dir)) {
    fm_flash('请先登录后再访问', 'warn');
    fm_redirect(fm_self() . '?login=1');
}
fm_enc_require($_dir);   // 加密文件夹：游客未解锁则跳解锁页
fm_render_manager($_dir);

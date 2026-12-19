<?php
/**
 * ============================================================
 *  密码哈希生成器 —— 文件管理器配套工具
 * ------------------------------------------------------------
 *  用途：忘记管理密码时，用本页生成新密码的哈希，
 *        然后替换 fm_config.php 中 'hash' => 的值即可，
 *        无需删除整个配置文件（用户名/根目录/邮箱等设置全部保留）。
 *
 *  使用流程：
 *    1. 下方输入新密码（可用随机按钮），点击生成
 *    2. 【推荐】把现有 fm_config.php 的内容粘贴到文本框，
 *       会自动替换 hash 并输出完整的新配置文件内容
 *    3. 用 FTP / 主机面板文件编辑器，将内容写回 fm_config.php
 *    4. 用新密码登录文件管理器
 *    5. ★ 用完请删除本文件 ★
 *
 *  安全说明：
 *    - 本页面【只读】：绝不读取、绝不修改服务器上的任何文件，
 *      因此即使被陌生人访问，也无法用它重置你的密码
 *    - 但它可以被任意访问，用完请删除
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

/* PRG 模式（Post/Redirect/Get）：POST 处理后重定向回本页，
   避免后退/刷新时浏览器弹出“重复提交”警告 */
if (session_status() === PHP_SESSION_NONE) {
    session_name('PGSESSID');
    session_set_cookie_params(array('httponly' => true, 'samesite' => 'Lax', 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')));
    session_start();
}

$hash = '';
$newPass = '';
$configOut = '';
$configErr = '';
$configVal = '';
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    $r = array('errors' => array(), 'hash' => '', 'newPass' => '', 'configOut' => '', 'configErr' => '');

    if ($do === 'hash') {
        $r['newPass'] = isset($_POST['password']) ? (string)$_POST['password'] : '';
        if (isset($_POST['config'])) $r['config'] = (string)$_POST['config'];
        if (strlen($r['newPass']) < 6) {
            $r['errors'][] = '密码长度至少 6 位';
        } else {
            $hash = password_hash($r['newPass'], PASSWORD_DEFAULT);
            if (!password_verify($r['newPass'], $hash)) $r['errors'][] = '生成异常，请重试';
            else $r['hash'] = $hash;

            /* 可选：粘贴现有配置，自动替换 hash 输出完整新文件内容 */
            $config = isset($_POST['config']) ? (string)$_POST['config'] : '';
            if (trim($config) !== '') {
                $count = 0;
                $configOut = preg_replace_callback(
                    "/('hash'\\s*=>\\s*)(['\"]).*?\\2/s",
                    function ($m) use ($hash) { return $m[1] . "'" . $hash . "'"; },
                    $config, 1, $count
                );
                if ($count === 0) $r['configErr'] = '未在粘贴内容中找到 \'hash\' 配置项，请确认粘贴的是完整的 fm_config.php 内容';
                else $r['configOut'] = $configOut;
            }
        }
    }

    $_SESSION['pg_result'] = $r;
    header('Location: ' . $_SERVER['REQUEST_URI']);   // PRG 重定向
    exit;
}

/* GET：取回上次提交的结果并清除（PRG） */
if (isset($_SESSION['pg_result'])) {
    $r = $_SESSION['pg_result'];
    unset($_SESSION['pg_result']);
    $errors    = $r['errors'];
    $hash      = $r['hash'];
    $newPass   = $r['newPass'];
    $configOut = $r['configOut'];
    $configErr = $r['configErr'];
    $configVal = isset($r['config']) ? $r['config'] : '';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>密码哈希生成器</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%232f7df6'/%3E%3Ctext x='32' y='44' font-size='34' text-anchor='middle'%3E%F0%9F%94%91%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="css/password-gen.css">
</head>
<body>
<div class="wrap">
  <div class="banner">
    <h1>🔑 密码哈希生成器</h1>
    <p>文件管理器配套工具 · 忘记密码时生成新哈希替换 fm_config.php</p>
  </div>

  <div class="help-bar">
    <button class="btn" type="button" onclick="openHelp()">📖 使用说明</button>
  </div>

  <?php foreach ($errors as $e): ?><div class="msg err"><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>

  <!-- 第一步：生成哈希 -->
  <div class="card">
    <h2><span class="step">1</span>生成新密码哈希</h2>
    <form method="post" autocomplete="off">
      <input type="hidden" name="do" value="hash">
      <label for="pw">新密码（至少 6 位，请牢记）</label>
      <div class="pw-wrap">
        <input id="pw" type="password" name="password" value="<?= htmlspecialchars($newPass, ENT_QUOTES, 'UTF-8') ?>" required minlength="6">
        <button type="button" class="pw-toggle" onclick="togglePw()">显示</button>
      </div>
      <div class="row" style="margin-top:8px">
        <button type="button" class="btn" onclick="genPass()">🎲 生成随机强密码</button>
        <button type="button" class="btn" onclick="copyValue('pw',this)">复制密码</button>
      </div>
      <label for="cfg">粘贴现有 fm_config.php 内容（可选，推荐——自动替换 hash 并保留其他全部设置）</label>
      <textarea id="cfg" name="config" rows="6" placeholder="&lt;?php&#10;/* 文件管理器配置（自动生成）... */&#10;return array('user' =&gt; 'admin', 'hash' =&gt; '$2y$10$...', ...);"><?= htmlspecialchars($configVal, ENT_QUOTES, 'UTF-8') ?></textarea>
      <button class="btn primary wide" type="submit">⚙ 生成哈希</button>
    </form>

    <?php if ($hash !== ''): ?>
    <div class="out">
      <div class="out-label"><span>新密码哈希（只读，替换到 fm_config.php 的 'hash' 值）</span><button type="button" class="cp" onclick="copyValue('out-hash',this)">复制</button></div>
      <input id="out-hash" class="ro" type="text" readonly onclick="this.select()" title="只读，请使用复制按钮" value="<?= htmlspecialchars($hash, ENT_QUOTES, 'UTF-8') ?>">

      <?php if ($configOut !== ''): ?>
      <div class="out-label"><span>完整的新 fm_config.php（只读，直接整文件覆盖即可，其他设置已保留）</span><button type="button" class="cp" onclick="copyValue('out-cfg',this)">复制</button></div>
      <textarea id="out-cfg" class="ro" rows="8" readonly onclick="this.select()" title="只读，请使用复制按钮"><?= htmlspecialchars($configOut, ENT_QUOTES, 'UTF-8') ?></textarea>
      <?php endif; ?>
      <div class="msg ok">✓ 生成成功（已自动验证）。请把它写回 fm_config.php 的 'hash' 值。</div>
    </div>
    <?php endif; ?>
  </div>

  <!-- 使用说明弹窗 -->
  <div class="modal-mask" id="help-modal" onclick="if(event.target===this)closeHelp()">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="help-title">
      <div class="modal-head"><span id="help-title">📖 使用说明</span><button type="button" class="modal-x" onclick="closeHelp()" title="关闭">×</button></div>
      <div class="modal-body">
    <div class="hintbox">
      <ol>
        <li>生成新密码哈希（推荐勾选粘贴现有配置，其他设置<b>原样保留</b>）。</li>
        <li>用 FTP 或主机面板的文件编辑器打开文件管理器目录下的 <b>fm_config.php</b>。</li>
        <li>把 <b>'hash' =&gt; '...'</b> 引号里的值替换为新哈希；或者直接用上方生成的完整配置内容覆盖整个文件。</li>
        <li>保存后回到文件管理器登录页，用新密码登录。</li>
        <li>若你在「账号设置」绑定过邮箱，登录时请输入 <b>邮箱 + 新密码</b>。</li>
        <li><b>★ 完成后删除本文件（password-gen.php）★</b></li>
      </ol>
      <div class="warnline">⚠ 本页面只读不写：不会读取或修改服务器上的任何文件，因此被陌生人访问也无法重置你的密码。但仍建议用完即删。</div>
    </div>
      </div>
      <div class="modal-foot">
        <button class="btn primary" type="button" onclick="closeHelp()">知道了</button>
      </div>
    </div>
  </div>

  <div class="footer">配套工具 · PHP <?= PHP_VERSION ?> · PASSWORD_DEFAULT = <?= (defined('PASSWORD_ARGON2ID') && PASSWORD_DEFAULT === PASSWORD_ARGON2ID) ? 'Argon2id' : 'bcrypt' ?></div>
</div>
<script src="js/password-gen.js"></script>
</body>
</html>

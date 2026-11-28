<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="format-detection" content="telephone=no,email=no,address=no">
<meta name="theme-color" content="#2563eb">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?= e(isset($title) ? $title : '登录') ?> · <?= e($siteName) ?></title>
<link rel="stylesheet" href="public/assets/css/app.css">
</head>
<body class="blank-body">
<?= $content ?>
</body>
</html>

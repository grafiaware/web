<!doctype html>
<html lang="<?= $langCode; ?>">
    <head>
        <base href="<?= $basePath; ?>">
        <title><?= $title; ?></title>
        <?php include "head/meta.php"; ?>
        <?php include "head/icon.php"; ?>
        <?php include "head/css.php"; ?>
        <?php include "head/scripts.php"; ?>
    </head>
    <body class="layout">
        <?php include "body/container.php"; ?>
        <?php include "body/scripts.php"; ?>
        <?= \Application\TestRecord\TestRecordButton::html() /* T3: záznam testu – jen vp.zaznam-testu */ ?>
    </body>
</html>


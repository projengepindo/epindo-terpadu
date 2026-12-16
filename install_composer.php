<?php

copy('https://getcomposer.org/installer', 'composer-setup.php');
require 'composer-setup.php';
$installer = new Composer\Installer\Installer();
$installer->setInstallPath('C:/Users/sudad/epindo-terpadu');
$installer->setFilename('composer.phar');
$installer->run();
echo "Done\n";

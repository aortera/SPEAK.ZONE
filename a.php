<?php
echo PHP_BINARY . PHP_EOL;
echo php_ini_loaded_file() . PHP_EOL;
print_r(PDO::getAvailableDrivers());
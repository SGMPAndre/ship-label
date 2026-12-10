<?php

use Laravel\Fortify\Features;

return [
    'home' => '/dashboard',
    'redirects' => ['logout' => '/login'],
    'features' => [Features::registration()],
];

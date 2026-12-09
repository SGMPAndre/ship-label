<?php

use Laravel\Fortify\Features;

return [
    'home' => '/dashboard',
    'features' => [Features::registration()],
];

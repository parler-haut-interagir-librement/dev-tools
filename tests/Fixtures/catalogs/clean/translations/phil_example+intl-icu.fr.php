<?php

declare(strict_types=1);

return [
    'inbox.unread' => '{count, plural, =0 {Aucun message} one {# message} many {# de messages} other {# messages}}',
    'greeting' => 'Bonjour {name}',
    'quoted' => "C''est '{littéral}' {count, plural, one {# '#'} other {# éléments}}",
    'nested' => ['by.gender' => '{gender, select, female {{count, plural, one {son livre} other {ses # livres}}} other {{count, plural, one {un livre} other {# livres}}}}'],
];

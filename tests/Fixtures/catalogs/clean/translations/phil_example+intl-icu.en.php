<?php

declare(strict_types=1);

return [
    'inbox.unread' => '{count, plural, =0 {No message} one {One message} other {# messages}}',
    'greeting' => 'Hello {name}',
    'quoted' => "It''s '{literal}' {count, plural, one {# '#'} other {# items}}",
    'nested' => ['by.gender' => '{gender, select, female {{count, plural, one {her book} other {her # books}}} other {{count, plural, one {a book} other {# books}}}}'],
];

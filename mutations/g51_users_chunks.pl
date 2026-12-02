# Only the first chunk of ids is processed.
my $from = q~        foreach (array_chunk(explode(',', self::$idstoupdate), static::ID_CHUNK) as $chunk) {~;
my $to = q~        foreach (array_slice(array_chunk(explode(',', self::$idstoupdate), static::ID_CHUNK), 0, 1) as $chunk) {~;
s/\Q$from\E/$to/s;

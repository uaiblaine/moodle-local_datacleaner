# Only the first chunk of ids is processed.
my $from = q~        return array_chunk(self::$idstoupdate, static::ID_CHUNK);~;
my $to = q~        return array_slice(array_chunk(self::$idstoupdate, static::ID_CHUNK), 0, 1);~;
s/\Q$from\E/$to/s;

# --force skips a pinned production URL.
my $from = q~        if (self::is_original_wwwroot_pinned()) {
            $pinned~;
my $to = q~        if (!$force && self::is_original_wwwroot_pinned()) {
            $pinned~;
s/\Q$from\E/$to/s;

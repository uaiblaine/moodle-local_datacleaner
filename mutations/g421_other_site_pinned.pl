# The notice shows while config.php pins the URL (LD12).
my $from = q~$stored === null || self::is_original_wwwroot_pinned() ||~;
my $to = q~$stored === null ||~;
s/\Q$from\E/$to/s;

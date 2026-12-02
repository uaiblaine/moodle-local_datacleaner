# The stored URL is written while config.php pins it.
my $from = q~        if (self::is_original_wwwroot_pinned()) {
            return get_string('error:originalwwwrootpinned', 'local_datacleaner');
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;

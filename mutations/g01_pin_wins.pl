# The stored URL wins over the pinned one.
my $from = q~        if (self::is_original_wwwroot_pinned()) {
            return self::get_pinned_original_wwwroot();
        }
        return self::get_stored_original_wwwroot();~;
my $to = q~        return self::get_stored_original_wwwroot();~;
s/\Q$from\E/$to/s;

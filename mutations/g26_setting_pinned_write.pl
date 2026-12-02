# The setting tries to save while pinned.
my $from = q~        if (lib::is_original_wwwroot_pinned()) {
            return '';
        }
        $validated~;
my $to = q~        $validated~;
s/\Q$from\E/$to/s;

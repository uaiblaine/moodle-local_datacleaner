# is_original_wwwroot() ignores the stored URL while a pin is set.
my $from = q~
            || self::same_site($CFG->wwwroot, self::get_stored_original_wwwroot());~;
my $to = q~;~;
s/\Q$from\E/$to/s;

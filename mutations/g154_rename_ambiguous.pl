# The upgrade moves a legacy key several environments share.
my $from = q~if (count($showtexts) > 1 || get_config(self::COMPONENT, $newkey) !== false) {~;
my $to = q~if (get_config(self::COMPONENT, $newkey) !== false) {~;
s/\Q$from\E/$to/s;

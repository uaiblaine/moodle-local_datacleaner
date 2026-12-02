# pin does not hide the stored production URL
my $from = q~if (self::same_site($wwwroot, self::get_stored_original_wwwroot())) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;

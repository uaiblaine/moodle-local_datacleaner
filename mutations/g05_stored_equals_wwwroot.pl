# The stored production URL equal to this site passes.
my $from = q~            } else if (self::same_site($wwwroot, $stored)) {~;
my $to = q~            } else if (false) {~;
s/\Q$from\E/$to/s;

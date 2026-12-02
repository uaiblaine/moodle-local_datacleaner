# A pinned production URL equal to this site passes.
my $from = q~            } else if (self::same_site($wwwroot, $pinned)) {~;
my $to = q~            } else if (false) {~;
s/\Q$from\E/$to/s;

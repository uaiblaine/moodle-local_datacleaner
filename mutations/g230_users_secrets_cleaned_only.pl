# The kept users keep their credentials and secrets.
my $from = q~$rules[] = [$rule, !($keepmfa && in_array($rule[0], self::MFA_TABLES, true))];~;
my $to = q~$rules[] = [$rule, false];~;
s/\Q$from\E/$to/s;

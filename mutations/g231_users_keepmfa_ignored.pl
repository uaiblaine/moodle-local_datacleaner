# keepkeptusersmfa is ignored: the kept users' MFA goes.
my $from = q~$rules[] = [$rule, !($keepmfa && in_array($rule[0], self::MFA_TABLES, true))];~;
my $to = q~$rules[] = [$rule, true];~;
s/\Q$from\E/$to/s;

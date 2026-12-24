# A step that names nobody counts as a removed user.
my $from = q~step.userid <> 0
                          AND NOT EXISTS (SELECT 1 FROM {user} actor~;
my $to = q~1 = 1
                          AND NOT EXISTS (SELECT 1 FROM {user} actor~;
s/\Q$from\E/$to/s;

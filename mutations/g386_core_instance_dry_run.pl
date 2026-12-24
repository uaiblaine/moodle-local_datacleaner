# A dry run empties the instance secrets (LD3).
my $from = q~                if ($dryrun) {
                    $count =~;
my $to = q~                if (false) {
                    $count =~;
s/\Q$from\E/$to/s;

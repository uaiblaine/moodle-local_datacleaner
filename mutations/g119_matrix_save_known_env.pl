# A save writes any posted environment id.
my $from = q~                    if (!array_key_exists($envid, $known)) {
                        continue;
                    }~;
my $to = q~                    if ($envid == '-1') {
                        continue;
                    }~;
s/\Q$from\E/$to/s;

# Only the listed logins of the instances are emptied, no name that reads as a secret (LD3).
my $from = q~                    || \local_datacleaner\local\secrets::is_secret_name($name)~;
my $to = q~                    || false~;
s/\Q$from\E/$to/s;

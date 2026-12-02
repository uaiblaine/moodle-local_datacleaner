# Password type settings of the admin tree are not secret by themselves.
my $from = q~                    $passwords[$plugin][$setting->name] = true;~;
my $to = q~~;
s/\Q$from\E/$to/s;

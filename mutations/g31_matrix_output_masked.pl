# The wash prints each matrix value.
my $from = q~                    mtrace("set_config {$label} = " . \local_datacleaner\local\secrets::MASK);~;
my $to = q~                    mtrace("set_config {$label} = {$config->value}");~;
s/\Q$from\E/$to/s;

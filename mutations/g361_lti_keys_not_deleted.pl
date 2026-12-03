# The LTI 1.3 key rows are not deleted, so core keeps the old pair.
my $from = q~                    unset_config($name, $plugin);
~;
my $to = q~~;
s/\Q$from\E/$to/s;

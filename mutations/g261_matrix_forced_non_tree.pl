# A forced value outside the admin tree is shown off production.
my $from = q~
                || !secrets::is_in_admin_tree($configname, $plugin)~;
my $to = q~~;
s/\Q$from\E/$to/s;

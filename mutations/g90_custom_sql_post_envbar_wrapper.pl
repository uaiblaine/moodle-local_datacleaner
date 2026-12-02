# The environments come from local_envbar directly.
my $from = q~foreach (\core\di::get(\local_datacleaner\local\envbar::class)->get_records() as $env) {~;
my $to = q~foreach ((class_exists('\local_envbar\local\envbarlib') ? \local_envbar\local\envbarlib::get_records() : []) as $env) {~;
s/\Q$from\E/$to/s;

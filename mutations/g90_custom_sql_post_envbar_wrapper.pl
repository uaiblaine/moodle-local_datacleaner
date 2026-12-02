# The environments come from local_envbar directly.
my $from = q~\core\di::get(\local_datacleaner\local\envbar::class)->get_records()~;
my $to = q~(class_exists('\local_envbar\local\envbarlib') ? \local_envbar\local\envbarlib::get_records() : [])~;
s/\Q$from\E/$to/s;

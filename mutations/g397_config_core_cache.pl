# A deleted core setting stays in core's cache (LD5).
my $from = q~        \cache_helper::invalidate_by_definition('core', 'config', [], 'core');
~;
my $to = q~~;
s/\Q$from\E/$to/s;

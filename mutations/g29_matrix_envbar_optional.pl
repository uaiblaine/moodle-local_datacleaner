# The matrix calls local_envbar directly.
my $from = q~        $prodwwwroot = lib::get_envbar_prod_wwwroot();~;
my $to = q~        $prodwwwroot = \local_envbar\local\envbarlib::getprodwwwroot();~;
s/\Q$from\E/$to/s;

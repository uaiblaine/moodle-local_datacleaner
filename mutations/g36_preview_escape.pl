# The preview prints names unescaped.
my $from = q~                <td>{{name}}</td>~;
my $to = q~                <td>{{{name}}}</td>~;
s/\Q$from\E/$to/s;

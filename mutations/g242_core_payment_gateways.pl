# The payment gateways keep their keys.
my $from = q~['ai_providers', 'sms_gateways', 'payment_gateways']~;
my $to = q~['ai_providers', 'sms_gateways']~;
s/\Q$from\E/$to/s;

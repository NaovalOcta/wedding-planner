<?php

use App\Mail\WeddingInvitationMail;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;

test('provides a named Brevo SMTP mailer without changing the active test mailer', function () {
    expect(config('mail.mailers.brevo'))
        ->toMatchArray([
            'transport' => 'smtp',
            'scheme' => 'smtp',
            'host' => 'smtp-relay.brevo.com',
            'port' => 587,
        ]);
    expect(config('mail.default'))->toBe('array');
});

test('renders the invitation token while escaping Wedding controlled display content', function () {
    $wedding = Wedding::factory()->create([
        'wedding_name' => '<script>alert("unexpected")</script>',
    ]);
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for(User::factory(), 'invitedUser')
        ->for(User::factory(), 'invitedBy')
        ->create();
    $token = bin2hex(random_bytes(32));

    $mail = new WeddingInvitationMail($invitation->load('wedding'), $token);
    $renderedMail = $mail->render();

    expect($renderedMail)->toContain($token);
    expect($renderedMail)->toContain('href="https://wedding-planner.example.com"');
    expect($renderedMail)->toContain('>Wedding Planner</a>');
    expect($renderedMail)->toContain('&lt;script&gt;alert(&quot;unexpected&quot;)&lt;/script&gt;');
    expect($renderedMail)->not->toContain('<script>alert("unexpected")</script>');

});

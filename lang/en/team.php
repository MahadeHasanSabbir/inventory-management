<?php

return [
    'members' => 'Team',
    'invitation' => 'Invitation',
    'invitations' => 'Invitations',
    'invite' => 'Invite member',
    'resend' => 'Resend',
    'revoke' => 'Revoke',
    'change_role' => 'Change role',
    'remove' => 'Remove',
    'no_invitations' => 'No pending invitations',

    'fields' => [
        'name' => 'Name',
        'email' => 'Email',
        'role' => 'Role',
        'member_since' => 'Member since',
        'invited_by' => 'Invited by',
        'expires' => 'Expires',
    ],

    'notifications' => [
        'invited' => 'Invitation sent to :email',
        'role_changed' => 'Role updated',
        'removed' => 'Member removed',
    ],

    'errors' => [
        'not_allowed' => 'You do not have permission to do that.',
        'cannot_invite_owner' => 'Ownership cannot be given by invitation. Invite the person first, then change their role.',
        'already_member' => 'This person is already a member of the company.',
        'not_member' => 'This person is not a member of the company.',
        'cannot_change_own_role' => 'You cannot change your own role.',
        'cannot_remove_self' => 'You cannot remove yourself.',
        'owner_only' => 'Only an owner can change another owner or grant ownership.',
        'invitation_invalid' => 'This invitation is invalid or has expired. Ask for a new one.',
        'invitation_other_email' => 'This invitation was sent to :email. Sign in with that address to accept it.',
        'company_suspended' => 'This company is currently suspended.',
    ],

    'accept' => [
        'title' => 'Join company',
        'body' => 'You have been invited to join :company as :role.',
        'action' => 'Accept invitation',
    ],

    'invitation_mail' => [
        'subject' => 'You are invited to join :company',
        'intro' => ':inviter invited you to join :company as :role.',
        'action' => 'Accept invitation',
        'expiry' => 'This invitation expires in :days days.',
        'ignore' => 'If you were not expecting this, you can ignore this email.',
    ],
];

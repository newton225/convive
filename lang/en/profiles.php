<?php

return [
    'title' => 'Profiles',
    'description' => 'Build your profiles from the application permission catalogue',
    'duplicate_name' => ':name (copy)',

    'sections' => [
        'custom' => 'Custom profiles',
        'permanent' => 'Permanent profiles',
        'empty' => 'There are no profiles in this list.',
    ],

    'starters' => [
        'owner' => 'Full access to the workspace. System profile, not editable.',
        'treasurer' => 'Checks payment proofs, exports and reconciles statements.',
        'host' => 'Checks tickets at the door and hosts the quiz game on the day of the event.',
        'reader' => 'Reads registrations and reports, changes nothing.',
    ],

    'matrix' => [
        'title' => 'Compare profiles',
        'description' => 'What each profile can do, module by module. To change a profile, open it.',
        'permission' => 'Module and action',
        'yes' => 'Allowed',
        'no' => 'Not allowed',
    ],

    'form' => [
        'create_title' => 'New profile',
        'edit_title' => 'Edit the :name profile',
        'intro' => 'Name the profile, then tick for each module what its holders may do. A greyed-out action is a permission you do not hold yourself: you cannot grant it.',
        'modules' => 'Modules and actions',
        'all' => 'All',
        'members_notice' => '{1} This profile is held by 1 member: the change applies to them immediately.|[2,*] This profile is held by :count members: the change applies to them immediately.',
        'back' => 'Back to profiles',
    ],

    'fields' => [
        'name' => 'Profile name',
        'name_placeholder' => 'For example: Front desk',
        'description' => 'Description',
        'description_placeholder' => 'What this profile is for',
        'permissions' => 'Permissions',
        'requires_two_factor' => 'Require two-factor authentication',
        'requires_two_factor_hint' => 'Carriers of this profile will have to turn on two-factor authentication to reach the organisation.',
    ],

    'actions' => [
        'create' => 'New profile',
        'duplicate' => 'Duplicate',
        'edit' => 'Edit profile',
        'delete' => 'Delete profile',
        'hide' => 'Hide',
        'show' => 'Offer again',
    ],

    'starter_hint' => 'Starter profile: it cannot be edited or deleted. Duplicate it to create a variant, or hide it to stop offering it.',
    'starter_hidden_hint' => "Hidden: it is no longer offered when inviting someone or changing a member's profile. Members who carry it keep it.",

    'members_dialog' => [
        'title' => 'Members with the :name profile',
        'show' => 'See the members with the :name profile',
        'empty' => 'Nobody has this profile.',
    ],

    'badges' => [
        'system' => 'System profile',
        'starter' => 'Starter profile',
        'hidden' => 'Hidden',
        'two_factor' => 'Two-factor required',
        'members' => '{0} No member|{1} 1 member|[2,*] :count members',
        'permissions' => '{0} No permission|{1} 1 permission|[2,*] :count permissions',
    ],

    'flash' => [
        'created' => 'Profile created.',
        'updated' => 'Profile updated.',
        'duplicated' => 'Profile duplicated.',
        'deleted' => 'Profile deleted.',
        'hidden' => 'Profile hidden: it is no longer offered in forms.',
        'shown' => 'Profile offered again.',
    ],

    'errors' => [
        'permission_not_held' => 'You cannot grant a permission you do not hold yourself.',
        'profile_stronger_than_actor' => 'This profile holds permissions you do not hold yourself.',
        'still_assigned' => 'This profile is carried by :count member(s). Reassign them before deleting it.',
        'system_profile' => 'The Owner profile is a system profile: it can be neither edited nor deleted.',
        'own_profile' => 'You cannot edit the profile you carry yourself.',
        'last_owner' => 'The organisation must keep at least one active Owner.',
    ],

    'confirm' => [
        'name' => 'Profile',
        'description' => 'Description',
        'permissions' => 'Permissions',
        'permissions_count' => '{0} No permission|{1} 1 permission|[2,*] :count permissions',
        'members' => 'Members',
    ],

    'confirm_delete' => [
        'title' => 'Delete profile',
        'description' => 'The ":name" profile will be deleted. This cannot be undone.',
        'members' => '{0} No member carries this profile.|{1} 1 member carries this profile: reassign them before deleting.|[2,*] :count members carry this profile: reassign them before deleting.',
    ],
];

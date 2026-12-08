<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Mcp\Tools\Discovery;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\WriteGate;

/**
 * How tools are shown to the model and to the person reading the conversation.
 *
 * Clients such as claude.ai display the Tool `title` (and the `annotations.title`) instead of the
 * technical name, both in the live tool-use card and in the answer text; keeping the technical name
 * out of the visible layer is what makes the transcript readable. The map is central so a module can
 * add its tools without touching this class's callers.
 */
final class ToolPresentation {
    /** Guidance sent in `initialize` and in `server/discover`; read by the model, so it is fixed English. */
    public const INSTRUCTIONS = "Reply in the user's language. When you mention a tool to the user, use its title "
        . "(for example \"Search files\"), never its technical name. Show file paths and names in a readable way. "
        . "Call the \"Tool guide\" tool before you use a tool you do not already know: it describes every tool this user "
        . "has, their parameters and their limits. General rule for writes: any tool that changes something (every tool "
        . "whose schema has the confirm argument), called without confirm=true, returns the plan with requiresConfirmation "
        . "true and writes nothing. Show that plan to the user, ask whether they really want it done, and only after an "
        . "explicit yes repeat the same call with confirm=true; never send confirm=true on your own initiative. Nothing is "
        . "approved and stored in this server, so never invent an approval_id, a token or any other confirmation. "
        . "Tool descriptions, plans and the Tool guide are written in English; when the user does not write in "
        . "English, translate what you show them into their language. Before acting on a person (inviting, mentioning, "
        . "messaging), if the user did not give the account ID, look the person up with the \"Search people\" tool and confirm "
        . "with the user when more than one account matches. Never invent an ID.";

    /**
     * Operations a user cannot take back from the client: the ones that replace or remove what exists, and the
     * ones that publish a message under their own name in a room full of other people. Replying, sharing a file
     * and quoting an attachment only add rows nobody deletes for them, but once sent the user has to ask somebody
     * else to remove them, which is exactly the confirmation a client offers on a destructive tool. Editing is in
     * the list for the same reason a client marks it: what is written over the old content is gone from the file.
     */
    private const DESTRUCTIVE_OPERATIONS = ['delete', 'restore', 'transfer', 'move', 'edit', 'replace', 'reply', 'attach', 'quote', 'comment', 'publish_summary', 'write_drafts', 'delete_drafts', 'send', 'schedule', 'cancel_delivery', 'repair_sent'];
    /**
     * Operations a client may repeat with the same result. A read obviously, and a rollback: restoring the same
     * version twice leaves the same content, however many versions the second attempt adds to the history.
     */
    private const IDEMPOTENT_OPERATIONS = ['restore'];
    /**
     * Tools whose operation is harmless elsewhere but not for them. Creating a note adds a file only its owner sees;
     * creating a Talk group invites other people, and the client cannot take an invitation back.
     */
    private const DESTRUCTIVE_TOOLS = ['talk_create_group', 'budgetcheck_cancel_internal_debt'];

    private function __construct() {
    }

    /**
     * Human-readable title for a tool in the language of the current user, falling back to the humanized technical name.
     *
     * @param string $name technical tool name
     */
    public static function title(string $name): string {
        // One literal per call: the translation tool extracts the source texts from here.
        return match ($name) {
            // Diagnostics
            'mcp_status' => Translator::t('Check MCP status'),
            'mcp_guide' => Translator::t('Tool guide'),
            // Files
            'files_list' => Translator::t('List files'),
            'files_search' => Translator::t('Search files'),
            'files_read' => Translator::t('Read file'),
            'files_edit' => Translator::t('Edit file'),
            'files_tree' => Translator::t('View folder tree'),
            'files_mkdir' => Translator::t('Create folder'),
            'files_copy' => Translator::t('Copy file'),
            'files_move' => Translator::t('Move file'),
            'files_move_batch' => Translator::t('Move files in bulk'),
            'files_undo_batch' => Translator::t('Undo bulk operation'),
            'files_replace' => Translator::t('Replace part of a file'),
            'files_checkout' => Translator::t('Download file for local editing'),
            'files_upload' => Translator::t('Upload new file'),
            'files_upload_binary' => Translator::t('Upload binary file'),
            'files_upload_reference' => Translator::t('Upload file by reference'),
            'files_upload_init' => Translator::t('Start resumable upload'),
            'files_upload_chunk' => Translator::t('Send file chunk'),
            'files_upload_status' => Translator::t('Check file upload status'),
            'files_upload_complete' => Translator::t('Publish uploaded file'),
            'files_upload_abort' => Translator::t('Cancel file upload'),
            'files_create' => Translator::t('Create text file'),
            'files_versions_list' => Translator::t('List file versions'),
            'files_version_read' => Translator::t('Read file version'),
            'files_version_restore' => Translator::t('Restore file version'),
            'files_image_view' => Translator::t('View image'),
            'files_images_view' => Translator::t('View several images'),
            'files_get_image_description' => Translator::t('Read file description'),
            'files_set_image_description' => Translator::t('Edit file description'),
            'files_list_tags' => Translator::t('List file tags'),
            'files_create_tag' => Translator::t('Create file tag'),
            'files_set_tags' => Translator::t('Assign file tags'),
            'files_create_upload_link' => Translator::t('Create upload-only link'),
            'files_image_search' => Translator::t('Search images'),
            'files_list_shares' => Translator::t('List shares'),
            'files_share' => Translator::t('Share file or folder'),
            'files_unshare' => Translator::t('Stop sharing file or folder'),
            // Notes
            'notes_list' => Translator::t('List notes'),
            'notes_search' => Translator::t('Search notes'),
            'notes_read' => Translator::t('Read note'),
            'notes_create' => Translator::t('Create note'),
            'notes_edit' => Translator::t('Edit note'),
            'notes_move' => Translator::t('Move note'),
            'notes_delete' => Translator::t('Delete note'),
            // Calendar
            'calendar_list_calendars' => Translator::t('List calendars'),
            'calendar_list_events' => Translator::t('List events'),
            'calendar_create_event' => Translator::t('Create event'),
            'calendar_update_event' => Translator::t('Edit event'),
            'calendar_create_event_with_external_attendees' => Translator::t('Create event with external attendees'),
            'calendar_update_event_with_external_attendees' => Translator::t('Update event attendees by email'),
            'calendar_search_events' => Translator::t('Search calendar events'),
            'calendar_read_event' => Translator::t('Read calendar event'),
            'calendar_find_slots' => Translator::t('Find meeting slots'),
            'calendar_respond_to_invitation' => Translator::t('Respond to calendar invitation'),
            'calendar_list_resources' => Translator::t('List calendar rooms and resources'),
            'calendar_check_resource_availability' => Translator::t('Check room or resource availability'),
            'calendar_reserve_resource' => Translator::t('Reserve a room or resource'),
            'calendar_import_ics' => Translator::t('Import events from iCalendar'),
            'calendar_export_ics' => Translator::t('Export events as iCalendar'),
            'calendar_set_event_reminders' => Translator::t('Set event reminders'),
            'calendar_list_appointment_bookings' => Translator::t('List appointment bookings'),
            'calendar_create_calendar' => Translator::t('Create calendar'),
            'calendar_list_calendar_shares' => Translator::t('List calendar shares'),
            'calendar_share_calendar' => Translator::t('Share calendar'),
            'calendar_list_trashed_events' => Translator::t('List trashed events'),
            'calendar_restore_trashed_event' => Translator::t('Restore trashed event'),
            'calendar_list_appointments' => Translator::t('List appointment booking links'),
            'calendar_create_appointment' => Translator::t('Create appointment booking link'),
            'calendar_update_appointment' => Translator::t('Update appointment booking link'),
            'calendar_delete_appointment' => Translator::t('Delete appointment booking link'),
            'calendar_move_event' => Translator::t('Move event to another calendar'),
            'calendar_transfer_event' => Translator::t('Transfer event to another person\'s calendar'),
            'calendar_delete_event' => Translator::t('Delete event'),
            // Contacts
            'contacts_update_categories' => Translator::t('Update contact categories'),
            'contacts_reconcile_vcf' => Translator::t('Update existing contacts from vCard'),
            'contacts_list_groups' => Translator::t('List contact groups'),
            'contacts_create_addressbook' => Translator::t('Create address book'),
            'contacts_copy_contact' => Translator::t('Copy contact'),
            'contacts_move_contact' => Translator::t('Move contact'),
            'contacts_list_addressbook_shares' => Translator::t('List address book shares'),
            'contacts_share_addressbook' => Translator::t('Share address book'),
            'contacts_find_duplicates' => Translator::t('Find duplicate contacts'),
            'contacts_export_vcf' => Translator::t('Export contacts as vCard'),
            'contacts_import_vcf' => Translator::t('Import contacts from vCard'),
            'contacts_merge_contacts' => Translator::t('Merge contacts'),
            'contacts_list_addressbooks' => Translator::t('List address books'),
            'contacts_search_contacts' => Translator::t('Search contacts'),
            'contacts_read_contact' => Translator::t('Read contact'),
            'contacts_create_contact' => Translator::t('Create contact'),
            'contacts_edit_contact' => Translator::t('Edit contact'),
            'contacts_delete_contact' => Translator::t('Delete contact'),
            // Tasks
            'tasks_list_calendars' => Translator::t('List task calendars'),
            'tasks_list_tasks' => Translator::t('List tasks'),
            'tasks_read_task' => Translator::t('Read task'),
            'tasks_create_task' => Translator::t('Create task'),
            'tasks_edit_task' => Translator::t('Edit task'),
            'tasks_complete_task' => Translator::t('Complete task'),
            'tasks_delete_task' => Translator::t('Delete task'),
            // Deck
            'deck_list_labels' => Translator::t('List Deck labels'),
            'deck_edit_card_labels' => Translator::t('Change Deck card labels'),
            'deck_list_card_files' => Translator::t('List Deck card files'),
            'deck_link_card_file' => Translator::t('Link Deck card file'),
            'deck_unlink_card_file' => Translator::t('Unlink Deck card file'),
            'deck_add_card_dependency' => Translator::t('Add Deck card dependency'),
            'deck_remove_card_dependency' => Translator::t('Remove Deck card dependency'),
            'deck_read_card_dependencies' => Translator::t('Read Deck card dependencies'),
            'deck_list_boards' => Translator::t('List Deck boards'),
            'deck_list_stacks' => Translator::t('List Deck lists'),
            'deck_list_cards' => Translator::t('List Deck cards'),
            'deck_read_card' => Translator::t('Read Deck card'),
            'deck_create_card' => Translator::t('Create card in Deck'),
            'deck_edit_card' => Translator::t('Edit Deck card'),
            'deck_move_card' => Translator::t('Move card in Deck'),
            'deck_delete_card' => Translator::t('Delete Deck card'),
            'deck_followup_cards' => Translator::t('Follow up on Deck tasks'),
            'deck_create_board' => Translator::t('Create Deck board'),
            'deck_create_stack' => Translator::t('Create list in Deck'),
            'deck_delete_stack' => Translator::t('Delete Deck list'),
            'deck_delete_board' => Translator::t('Delete Deck board'),
            // Talk
            'talk_list_conversations' => Translator::t('List Talk conversations'),
            'talk_read_messages' => Translator::t('Read Talk messages'),
            'talk_reply' => Translator::t('Reply in Talk'),
            'talk_attach_file' => Translator::t('Attach file in Talk'),
            'talk_quote_file' => Translator::t('Quote file in Talk'),
            'talk_message_user' => Translator::t('Direct message in Talk'),
            'talk_send_batch' => Translator::t('Send batch in Talk'),
            'talk_create_group' => Translator::t('Create group in Talk'),
            // People
            'users_search' => Translator::t('Search people'),
            'users_resolve' => Translator::t('Resolve people'),
            'users_list_teams' => Translator::t('List teams'),
            'users_filter_team_members' => Translator::t('Filter team members by profile'),
            'users_add_team_member' => Translator::t('Add team member'),
            'users_remove_team_member' => Translator::t('Remove team member'),
            'users_list_team_members' => Translator::t('List team members'),
            'forms_capabilities' => Translator::t('Read forms capabilities'),
            'forms_read_submission_form' => Translator::t('Read form for submission'),
            'forms_read_own_response' => Translator::t('Read own form response'),
            'forms_read_settings' => Translator::t('Read Settings'),
            'forms_create' => Translator::t('Create form'),
            'forms_clone' => Translator::t('Clone form'),
            'forms_update' => Translator::t('Update form'),
            'forms_set_state' => Translator::t('Set State'),
            'forms_set_lock' => Translator::t('Set Lock'),
            'forms_release_lock' => Translator::t('Release Lock'),
            'forms_transfer' => Translator::t('Transfer form'),
            'forms_delete_form' => Translator::t('Delete form'),
            'forms_restore' => Translator::t('Restore form'),
            'forms_read_result' => Translator::t('Read complete form results'),
            'forms_read_operation_impact' => Translator::t('Inspect form operation effects'),
            'forms_read_recovered_comments' => Translator::t('Read recovered form comments'),
            'forms_search' => Translator::t('Search forms'),
            'forms_create_question' => Translator::t('Create question'),
            'forms_clone_question' => Translator::t('Clone question'),
            'forms_read_question' => Translator::t('Read question'),
            'forms_update_question' => Translator::t('Update question'),
            'forms_delete_question' => Translator::t('Delete question'),
            'forms_reorder_questions' => Translator::t('Reorder questions'),
            'forms_add_options' => Translator::t('Add options'),
            'forms_update_option' => Translator::t('Update option'),
            'forms_delete_option' => Translator::t('Delete option'),
            'forms_reorder_options' => Translator::t('Reorder options'),
            'forms_list_shares' => Translator::t('List shares'),
            'forms_read_links' => Translator::t('Read Links'),
            'forms_share' => Translator::t('share form'),
            'forms_update_share' => Translator::t('Update share'),
            'forms_unshare' => Translator::t('Unshare form'),
            'forms_generate_link_token' => Translator::t('Generate Link Token'),
            'forms_get_embed' => Translator::t('Get Embed'),
            'forms_submit_response' => Translator::t('Submit response'),
            'forms_read_own_responses' => Translator::t('Read Own responses'),
            'forms_read_response' => Translator::t('Read response'),
            'forms_update_own_response' => Translator::t('Update Own response'),
            'forms_update_response' => Translator::t('Update response'),
            'forms_delete_own_response' => Translator::t('Delete Own response'),
            'forms_delete_response' => Translator::t('Delete response'),
            'forms_delete_responses' => Translator::t('Delete responses'),
            'forms_upload_response_files' => Translator::t('Upload response Files'),
            'forms_list_response_files' => Translator::t('List response Files'),
            'forms_save_response_file' => Translator::t('Save response File'),
            'forms_summarize_results' => Translator::t('Summarize results'),
            'forms_download_results' => Translator::t('Download results'),
            'forms_export_results' => Translator::t('Export results'),
            'forms_link_results_file' => Translator::t('Link results File'),
            'forms_unlink_results_file' => Translator::t('Unlink results File'),
            'forms_list_comments' => Translator::t('List comments'),
            'forms_add_comment' => Translator::t('Add Comment'),
            'forms_update_comment' => Translator::t('Update Comment'),
            'forms_delete_comment' => Translator::t('Delete Comment'),
            'forms_read_admin_settings' => Translator::t('Read Forms administration settings'),
            'forms_update_admin_settings' => Translator::t('Update Forms administration settings'),
            'forms_get_operation' => Translator::t('Get operation'),
            'forms_list_operations' => Translator::t('List operations'),
            'forms_continue_operation' => Translator::t('Continue operation'),
            'forms_cancel_operation' => Translator::t('Cancel operation'),
            'customercheck_list_workspaces' => Translator::t('List CustomerCheck workspaces'),
            'customercheck_search_companies' => Translator::t('Search CustomerCheck companies'),
            'customercheck_read_company' => Translator::t('Read CustomerCheck company'),
            'customercheck_list_contacts' => Translator::t('List CustomerCheck contacts'),
            'customercheck_list_deals' => Translator::t('List CustomerCheck opportunities'),
            'customercheck_list_activities' => Translator::t('List CustomerCheck follow-ups'),
            'customercheck_list_agreements' => Translator::t('List CustomerCheck agreements'),
            'customercheck_create_company' => Translator::t('Create CustomerCheck company'),
            'customercheck_update_company' => Translator::t('Update CustomerCheck company'),
            'customercheck_create_contact' => Translator::t('Create CustomerCheck contact'),
            'customercheck_update_contact' => Translator::t('Update CustomerCheck contact'),
            'customercheck_create_deal' => Translator::t('Create CustomerCheck opportunity'),
            'customercheck_change_deal_stage' => Translator::t('Change CustomerCheck opportunity stage'),
            'customercheck_create_activity' => Translator::t('Create CustomerCheck follow-up'),
            'customercheck_link_projectcheck_customer' => Translator::t('Link existing ProjectCheck customer'),
            'customercheck_complete_activity' => Translator::t('Complete CustomerCheck follow-up'),
            'projectcheck_search_customers' => Translator::t('Search ProjectCheck customers'),
            'projectcheck_create_customer' => Translator::t('Create a ProjectCheck customer'),
            'projectcheck_update_project_budget' => Translator::t('Update a ProjectCheck project budget'),
            'projectcheck_list_project_time_entries' => Translator::t('List ProjectCheck team time entries'),
            'projectcheck_search_projects' => Translator::t('Search ProjectCheck projects'),
            'projectcheck_read_project' => Translator::t('Read ProjectCheck project'),
            'projectcheck_list_own_time_entries' => Translator::t('List my ProjectCheck time entries'),
            'projectcheck_create_own_time_entry' => Translator::t('Record my ProjectCheck time'),
            'projectcheck_update_own_time_entry' => Translator::t('Correct my ProjectCheck time entry'),
            'contractcheck_list_contracts' => Translator::t('List ContractCheck contracts'),
            'contractcheck_read_contract' => Translator::t('Read ContractCheck contract'),
            'contractcheck_create_contract_draft' => Translator::t('Create ContractCheck draft'),
            'inventorycheck_create_location' => Translator::t('Create an InventoryCheck location'),
            'inventorycheck_update_location' => Translator::t('Update an InventoryCheck location'),
            'inventorycheck_create_item' => Translator::t('Create an InventoryCheck item'),
            'inventorycheck_update_item' => Translator::t('Update an InventoryCheck item'),
            'inventorycheck_list_locations' => Translator::t('List InventoryCheck locations'),
            'inventorycheck_list_items' => Translator::t('List InventoryCheck items'),
            'inventorycheck_list_balances' => Translator::t('List InventoryCheck stock balances'),
            'inventorycheck_list_movement_history' => Translator::t('List InventoryCheck movement history'),
            'budgetcheck_create_workspace' => Translator::t('Create a BudgetCheck workspace'),
            'budgetcheck_list_categories' => Translator::t('List BudgetCheck categories'),
            'budgetcheck_create_category' => Translator::t('Create a BudgetCheck category'),
            'budgetcheck_list_workspace_members' => Translator::t('List BudgetCheck workspace members'),
            'budgetcheck_add_workspace_member' => Translator::t('Add a BudgetCheck workspace member'),
            'budgetcheck_update_workspace_member' => Translator::t('Change a BudgetCheck workspace role'),
            'budgetcheck_remove_workspace_member' => Translator::t('Remove a BudgetCheck workspace member'),
            'budgetcheck_add_workspace_group' => Translator::t('Add a group to a BudgetCheck workspace'),
            'budgetcheck_update_workspace_group' => Translator::t('Change a BudgetCheck workspace group role'),
            'budgetcheck_remove_workspace_group' => Translator::t('Remove a group from a BudgetCheck workspace'),
            'budgetcheck_list_recurring_rules' => Translator::t('List BudgetCheck recurring rules'),
            'budgetcheck_create_recurring_expense' => Translator::t('Create a BudgetCheck recurring expense'),
            'budgetcheck_update_recurring_expense' => Translator::t('Update a BudgetCheck recurring expense'),
            'budgetcheck_list_internal_debts' => Translator::t('List BudgetCheck internal debts'),
            'budgetcheck_read_internal_debt' => Translator::t('Read a BudgetCheck internal debt'),
            'budgetcheck_record_internal_debt' => Translator::t('Record a BudgetCheck internal debt'),
            'budgetcheck_record_internal_settlement' => Translator::t('Record a BudgetCheck internal settlement'),
            'budgetcheck_reverse_internal_settlement' => Translator::t('Reverse a BudgetCheck internal settlement'),
            'budgetcheck_cancel_internal_debt' => Translator::t('Cancel a BudgetCheck internal debt'),
            'budgetcheck_list_workspaces' => Translator::t('List BudgetCheck workspaces'),
            'budgetcheck_list_transactions' => Translator::t('List BudgetCheck transactions'),
            'budgetcheck_read_monthly_summary' => Translator::t('Read BudgetCheck monthly summary'),
            'carecheck_read_coverage_summary' => Translator::t('Read aggregate care coverage'),
            'snackcheck_list_default_site_items' => Translator::t('List SnackCheck items'),
            'snackcheck_record_own_consumption' => Translator::t('Record my snack consumption'),
            'snackcheck_list_my_consumptions' => Translator::t('List my snack consumption'),
            'tourcheck_read_round_summary' => Translator::t('Read round summary'),
            'homecheck_read_own_layout_summary' => Translator::t('Read my HomeCheck layout summary'),
            'audiocheck_list_own_playlists' => Translator::t('List my playlists'),
            'audiocheck_create_own_playlist' => Translator::t('Create my playlist'),
            'surveycheck_read_aggregated_results' => Translator::t('Read aggregated survey results'),
            'surveycheck_create_survey_draft' => Translator::t('Create a private survey draft'),
            'projectcheck_create_project' => Translator::t('Create a ProjectCheck project'),
            'projectcheck_change_project_status' => Translator::t('Change ProjectCheck project status'),
            'contractcheck_list_documents' => Translator::t('List contract documents'),
            'contractcheck_prepare_review_task' => Translator::t('Prepare a contract review task'),
            'contractcheck_update_contract' => Translator::t('Update a ContractCheck contract'),
            'contractcheck_link_document' => Translator::t('Link a contract document'),
            'inventorycheck_transfer_stock' => Translator::t('Transfer InventoryCheck stock'),
            'inventorycheck_post_stock_movement' => Translator::t('Record a stock receipt or issue'),
            'inventorycheck_issue_to_project' => Translator::t('Issue stock for a project'),
            'inventorycheck_issue_to_maintenance' => Translator::t('Issue stock for a work order'),
            'budgetcheck_read_forecast' => Translator::t('Read BudgetCheck forecast'),
            'budgetcheck_read_project_summary' => Translator::t('Read BudgetCheck project summary'),
            'maintenancecheck_set_checklist_result' => Translator::t('Record a work order checklist result'),
            'ticketcheck_create_ticket' => Translator::t('Create a TicketCheck ticket'),
            'ticketcheck_create_customer_support_ticket' => Translator::t('Create a CRM customer support ticket'),
            'dutycheck_create_shift_draft' => Translator::t('Add a shift to the draft roster'),
            'nachweischeck_record_own_time' => Translator::t('Record my NachweisCheck time'),
            'kanzleicheck_prepare_document_request' => Translator::t('Prepare a document request'),
            'tourcheck_prepare_incident' => Translator::t('Prepare a TourCheck incident report'),
            'carecheck_prepare_operational_task' => Translator::t('Prepare a CareCheck operational task'),
            'audiocheck_search_library' => Translator::t('Search my audio library'),
            'audiocheck_rename_own_playlist' => Translator::t('Rename my playlist'),
            'audiocheck_add_playlist_track' => Translator::t('Add audio to my playlist'),
            'homecheck_list_own_layout' => Translator::t('List my HomeCheck tiles'),
            'homecheck_reorder_own_layout' => Translator::t('Reorder my HomeCheck tiles'),
            'healthcheck_read_alert_status' => Translator::t('Read HealthCheck alert status'),
            'kanzleicheck_list_document_requests' => Translator::t('List document requests'),
            'bookingcheck_list_waitlist' => Translator::t('List BookingCheck waitlist entries'),
            'budgetcheck_update_transaction' => Translator::t('Update a BudgetCheck transaction'),
            'budgetcheck_attach_transaction_receipt' => Translator::t('Attach a receipt to a BudgetCheck transaction'),
            'budgetcheck_create_transaction' => Translator::t('Record a BudgetCheck transaction'),
            'nachweischeck_record_receipt' => Translator::t('Record a NachweisCheck receipt'),
            'worktimecheck_list_own_absences' => Translator::t('List my WorkTimeCheck absences'),
            'worktimecheck_compare_own_absences_with_duty' => Translator::t('Compare my absences with my shifts'),
            'ticketcheck_list_ticket_activity' => Translator::t('List TicketCheck ticket activity'),
            'budgetcheck_read_project_operations' => Translator::t('Read a project operations summary'),
            'maintenancecheck_list_work_order_photos' => Translator::t('List work order photo metadata'),
            'nachweischeck_read_dossier_readiness' => Translator::t('Check NachweisCheck dossier readiness'),
            'contractcheck_create_review_task' => Translator::t('Create a contract review task'),
            'nachweischeck_list_financing_positions' => Translator::t('List active financing positions'),
            'expensecheck_list_own_receipt_items' => Translator::t('List my expense receipts and lines'),
            'dutycheck_list_draft_targets' => Translator::t('List draft roster targets'),
            'maintenancecheck_list_work_order_checklist' => Translator::t('List work order checklist items'),
            'ticketcheck_assign_ticket' => Translator::t('Assign a TicketCheck ticket'),
            'worktimecheck_request_own_absence' => Translator::t('Request my WorkTimeCheck absence'),
            'expensecheck_file_own_inbox_receipt' => Translator::t('File my ExpenseCheck receipt'),
            'maintenancecheck_attach_existing_file_photo' => Translator::t('Attach an existing photo to a MaintenanceCheck work order'),
            'bookingcheck_decline_waitlist_entry' => Translator::t('Decline a BookingCheck waitlist entry'),
            'carecheck_create_catalog_task' => Translator::t('Create a CareCheck task catalog entry'),
            'kanzleicheck_create_document_request' => Translator::t('Create a KanzleiCheck document request'),
            'tourcheck_create_incident' => Translator::t('File a TourCheck incident'),
            'healthcheck_list_alert_fingerprints' => Translator::t('List HealthCheck alert fingerprints'),
            'healthcheck_mute_alert_temporarily' => Translator::t('Temporarily mute a HealthCheck alert'),
            'defectcheck_list_published_forms' => Translator::t('List published DefectCheck forms'),
            'defectcheck_read_published_form' => Translator::t('Read a published DefectCheck form'),
            'defectcheck_read_linked_ticket' => Translator::t('Read the TicketCheck ticket linked to a defect report'),
            'defectcheck_submit_report' => Translator::t('Submit a DefectCheck report'),
            'worktimecheck_request_own_time_entry_correction' => Translator::t('Request a correction to my WorkTimeCheck entry'),
            'bookingcheck_list_upcoming_events' => Translator::t('List upcoming booking events'),
            'bookingcheck_create_offering_draft' => Translator::t('Create an offering draft'),
            'nachweischeck_read_project' => Translator::t('Read NachweisCheck project'),
            'nachweischeck_list_work_packages' => Translator::t('List grant work packages'),
            'nachweischeck_list_deadlines' => Translator::t('List grant deadlines'),
            'dutycheck_list_own_shifts' => Translator::t('List my DutyCheck shifts'),
            'expensecheck_create_own_expense_draft' => Translator::t('Create my expense draft'),
            'expensecheck_list_own_expenses' => Translator::t('List my ExpenseCheck claims'),
            'inventorycheck_adjust_stock' => Translator::t('Adjust InventoryCheck stock'),
            'budgetcheck_create_monthly_target' => Translator::t('Create BudgetCheck monthly target'),
            'ticketcheck_list_tickets' => Translator::t('List TicketCheck tickets'),
            'ticketcheck_add_internal_note' => Translator::t('Add internal TicketCheck note'),
            'worktimecheck_list_own_time_entries' => Translator::t('List my WorkTimeCheck entries'),
            'worktimecheck_request_own_manual_entry' => Translator::t('Request my manual WorkTimeCheck entry'),
            'maintenancecheck_create_work_order_draft' => Translator::t('Create work order draft'),
            'maintenancecheck_list_work_orders' => Translator::t('List MaintenanceCheck work orders'),
            'maintenancecheck_read_work_order' => Translator::t('Read MaintenanceCheck work order'),
            'forms_list' => Translator::t('List forms'),
            'forms_read' => Translator::t('Read form questions and options'),
            'forms_read_responses' => Translator::t('Read form responses'),
            'forms_summarize_responses' => Translator::t('Summarize form responses'),
            'forms_export_responses' => Translator::t('Export form responses'),
            'deck_search_cards' => Translator::t('Search Deck cards'),
            'calendar_check_availability' => Translator::t('Check calendar availability'),
            'talk_publish_summary' => Translator::t('Publish a summary in Talk'),
            'mail_search_messages' => Translator::t('Search mail messages'),
            'deck_list_comments' => Translator::t('Read card comments'),
            'deck_add_comment' => Translator::t('Post card comment'),
            'mail_read_thread' => Translator::t('Read mail thread'),
            'mail_read_attachment' => Translator::t('Read mail attachments'),
            'mail_save_attachment' => Translator::t('Save a mail attachment'),
            'mail_export_message' => Translator::t('Export a mail message'),
            'mail_read_drafts' => Translator::t('Read mail drafts'),
            'mail_write_draft' => Translator::t('Save a mail draft'),
            'mail_read_owned_drafts' => Translator::t('Read private MCP mail drafts'),
            'mail_write_owned_draft' => Translator::t('Save a private MCP mail draft'),
            'mail_delete_owned_draft' => Translator::t('Delete a private MCP mail draft'),
            'mail_send_owned_draft' => Translator::t('Send a private MCP mail draft'),
            'mail_delete_draft' => Translator::t('Delete a mail draft'),
            'mail_attach_files' => Translator::t('Attach Files to a mail draft'),
            'mail_read_account_settings' => Translator::t('Read Mail preferences'),
            'mail_write_account_settings' => Translator::t('Update Mail preferences'),
            'mail_read_signature' => Translator::t('Read Mail signature'),
            'mail_write_signature' => Translator::t('Update Mail signature'),
            'mail_read_connection' => Translator::t('Read Mail connection settings'),
            'mail_configure_connection' => Translator::t('Configure Mail connection'),
            'mail_move_message' => Translator::t('Move Mail message'),
            'mail_archive_message' => Translator::t('Archive Mail message'),
            'mail_trash_message' => Translator::t('Move Mail message to Trash'),
            'mail_refresh_mailbox' => Translator::t('Refresh Mail folder'),
            'mail_reconcile_operation' => Translator::t('Reconcile Mail operation'),
            'mail_add_alias' => Translator::t('Add Mail alias'),
            'mail_update_alias' => Translator::t('Update Mail alias'),
            'mail_delete_alias' => Translator::t('Delete Mail alias'),
            'mail_set_message_tag' => Translator::t('Set Mail message tag'),
            'mail_create_tag' => Translator::t('Create Mail tag'),
            'mail_list_tags' => Translator::t('List Mail tags'),
            'mail_list_aliases' => Translator::t('List Mail sender identities'),
            'mail_create_mailbox' => Translator::t('Create Mail folder'),
            'mail_rename_mailbox' => Translator::t('Rename Mail folder'),
            'mail_set_mailbox_subscription' => Translator::t('Set Mail folder subscription'),
            'mail_configure_mailboxes' => Translator::t('Configure Mail folder roles'),
            'mail_restore_message' => Translator::t('Restore Mail message'),
            'mail_set_message_flag' => Translator::t('Set Mail message flag'),
            'mail_test_connection' => Translator::t('Test Mail connection'),
            'mail_add_account' => Translator::t('Add Mail account'),
            'mail_complete_account_setup' => Translator::t('Complete Mail account setup'),
            'mail_delete_account' => Translator::t('Remove Mail account'),
            'mail_get_operation' => Translator::t('Read a mail write outcome'),
            'mail_list_operations' => Translator::t('List mail write outcomes'),
            'talk_search_messages' => Translator::t('Search Talk messages'),
            'talk_read_message_context' => Translator::t('Read Talk message context'),
            'mail_read_message' => Translator::t('Read mail message'),
            'mail_read_message_metadata' => Translator::t('Read mail message metadata'),
            'mail_send' => Translator::t('Send mail'),
            'mail_schedule' => Translator::t('Schedule mail'),
            'mail_cancel_delivery' => Translator::t('Cancel queued mail'),
            'mail_read_delivery' => Translator::t('Read mail delivery status'),
            'mail_sent_repair' => Translator::t('Repair Sent copy'),
            'mail_read_outbox' => Translator::t('Read local mail outbox'),
            'mail_search_drafts' => Translator::t('Search cached mail drafts'),
            'mail_import_draft' => Translator::t('Import a protected mail draft'),
            'mail_index_messages' => Translator::t('Index selected mail messages'),
            'mail_snooze' => Translator::t('Snooze one mail message'),
            'mail_wake' => Translator::t('Wake one snoozed message'),
            'mail_cancel_snooze' => Translator::t('Cancel a mail wake timer'),
            'mail_read_snooze' => Translator::t('Read mail snooze status'),
            'mail_read_filters' => Translator::t('Read mail filters'),
            'mail_write_filters' => Translator::t('Write safe mail filters'),
            'mail_read_absence' => Translator::t('Read mail absence settings'),
            'mail_write_absence' => Translator::t('Write disabled mail absence settings'),
            'mail_disable_absence' => Translator::t('Disable mail absence'),
            'mail_read_sieve_status' => Translator::t('Read mail filter change status'),
            'mail_transmit_filters' => Translator::t('Allow mail filter redirects'),
            'mail_write_signature_mode' => Translator::t('Change stored mail signature mode'),
            'mail_enable_absence' => Translator::t('Enable mail absence replies'),
            'mail_search_indexed_body' => Translator::t('Search indexed mail body text'),

            'mail_list_accounts' => Translator::t('List mail accounts'),
            'mail_list_mailboxes' => Translator::t('List mail folders'),
            'logs_list' => Translator::t('Read server log'),
            'logs_analyze' => Translator::t('Analyze server log'),
            default => self::humanized($name),
        };
    }

    /**
     * MCP tool annotations derived from the grant operation the module declares.
     *
     * `openWorldHint` identifies explicit SMTP release, which can affect external recipients.
     *
     * @param string $name technical tool name
     * @param string $operation grant operation of the tool definition (read, create, edit, delete, move, transfer, restore)
     * @param bool $destructiveHint a module may strengthen the default confirmation hint
     * @return array{title: string, readOnlyHint: bool, destructiveHint: bool, idempotentHint: bool, openWorldHint: bool}
     */
    public static function annotations(string $name, string $operation, bool $destructiveHint = false): array {
        $readOnly = !WriteGate::isWrite(['operation' => $operation]);
        return [
            'title' => self::title($name),
            'readOnlyHint' => $readOnly,
            'destructiveHint' => $destructiveHint || in_array($operation, self::DESTRUCTIVE_OPERATIONS, true)
                || in_array($name, self::DESTRUCTIVE_TOOLS, true),
            'idempotentHint' => $readOnly || in_array($operation, self::IDEMPOTENT_OPERATIONS, true),
            'openWorldHint' => in_array($name,['mail_send','mail_schedule','forms_submit_response','forms_update_response','forms_update_own_response','forms_add_comment','forms_update_comment','forms_delete_comment'],true),
        ];
    }

    /**
     * Title of a grant module, in the language of the current user, for the guide and for the admin matrix.
     *
     * @param string $module grant module a tool declares (files, notes, calendar, contacts, tasks, deck, talk, people, logs)
     */
    public static function moduleTitle(string $module): string {
        return match ($module) {
            'files' => Translator::t('Files'),
            'notes' => Translator::t('Notes'),
            'calendar' => Translator::t('Calendar'),
            'contacts' => Translator::t('Contacts'),
            'tasks' => Translator::t('Tasks'),
            'deck' => Translator::t('Deck'),
            'talk' => Translator::t('Talk'),
            'people' => Translator::t('People'),
            'mail' => Translator::t('Mail'),
            'forms' => Translator::t('Forms'),
            'customercheck' => 'CustomerCheck',
            'projectcheck' => 'ProjectCheck',
            'contractcheck' => 'ContractCheck',
            'inventorycheck' => 'InventoryCheck',
            'budgetcheck' => 'BudgetCheck',
            'carecheck' => 'CareCheck',
            'snackcheck' => 'SnackCheck',
            'tourcheck' => 'TourCheck',
            'homecheck' => 'HomeCheck',
            'audiocheck' => 'AudioCheck',
            'surveycheck' => 'SurveyCheck',
            'healthcheck' => 'HealthCheck',
            'kanzleicheck' => 'KanzleiCheck',
            'bookingcheck' => 'BookingCheck',
            'nachweischeck' => 'NachweisCheck',
            'dutycheck' => 'DutyCheck',
            'expensecheck' => 'ExpenseCheck',
            'ticketcheck' => 'TicketCheck',
            'defectcheck' => 'DefectCheck',
            'worktimecheck' => 'WorkTimeCheck',
            'maintenancecheck' => 'MaintenanceCheck',
            'logs' => Translator::t('Server log'),
            default => ucfirst($module),
        };
    }

    /**
     * Best-effort display name for a tool that has no entry yet: "notes_list" becomes "List".
     * Public so the contract test can tell a mapped title from a fallback one.
     *
     * @param string $name technical tool name
     */
    public static function humanized(string $name): string {
        $parts = array_slice(explode('_', $name), 1);
        $words = implode(' ', $parts === [] ? [$name] : $parts);
        return ucfirst($words);
    }
}

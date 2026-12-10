<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Contract\NextcloudApi;

/**
 * What the app relies on from Nextcloud beyond what {@see LibScanner} finds by itself, for
 * {@see NextcloudApiContractTest}.
 *
 * The scanner sees every Nextcloud class named in lib/ and every method name called there. It cannot see the
 * parameters: Talk is held in untyped objects and Deck is resolved by class name, so a positional argument that moved
 * between releases (as `ChatManager::addSystemMessage()` gained `$participant` in Talk 21.1.4) would only fail on that
 * server. {@see self::POSITIONAL} lists those calls with the parameters the app fills, in order.
 */
final class NextcloudApiUsage {
    /**
     * Releases each fixture of tests/fixtures/nextcloud-api is generated from: the oldest release of every declared
     * Nextcloud major, with the oldest Deck and Talk MCP supports on it ({@see \OCA\Mcp\Access\AppAvailability\AppEnablement}).
     */
    public const SOURCES = [
        '31' => ['server' => '31.0.0', 'deck' => '1.15.0', 'spreed' => '21.1.4'],
        '32' => ['server' => '32.0.0', 'deck' => '1.16.0', 'spreed' => '22.0.0'],
        '33' => ['server' => '33.0.0', 'deck' => '1.17.0', 'spreed' => '23.0.0'],
        '34' => ['server' => '34.0.0', 'deck' => '1.18.0', 'spreed' => '24.0.0'],
        '35' => ['server' => '35.0.0', 'deck' => '1.19.0', 'spreed' => '25.0.0'],
    ];

    /** Custom dependency markers: qualified native source/native integration, never upstream API fixtures. */
    public const QUALIFIED_NATIVE_CLASSES = [
        'OCA\\Forms\\Mcp\\Guard' => ['AppInfo/Application.php'],
        'OCA\\Forms\\Mcp\\Service\\CircleRuntime' => ['AppInfo/Application.php'],
        'OCA\\Forms\\Mcp\\BeforeEffect' => ['Modules/Forms/Integration/FormsNativeGateway.php'],
        'OCA\\Mail\\Db\\PgDirectConnection' => ['Modules/Mail/Integration/MailDraftStorage.php','Modules/Mail/Integration/MailCredentialStorage.php'],
        'OCA\\Mail\\Transmission\\BeforeWireBlock' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\DeliveryAuthorization' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedDelivery' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedSnooze' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedSieveSettings' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedSignatureMode' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\SentCopyRepair' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Exception\\ContentCommitUnknown' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedContentReader' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedDraftImport' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedDraftSearch' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Service\\GuardedBodyIndex' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Db\\BoundedMailMetadata' => ['Modules/Mail/Integration/MailServices.php'],
        'OCA\\Mail\\Exception\\DraftAdmissionFailure' => ['Modules/Mail/Integration/NativeDraftWrites.php','Modules/Mail/Integration/NativeSetupEvidence.php'],
        'OCA\\Mail\\Authorization\\SetupEvidence' => ['Modules/Mail/Integration/MailServices.php'],
    ];

    /**
     * Classes lib/ names that the fixtures do not carry, by app: the Guests app is not part of the trees the fixtures are
     * generated from. {@see \OCA\Mcp\Access\Guests\GuestRestrictions} resolves these services by name and refuses the
     * request when one is missing or fails, and Integration/Guests/GuestRestrictionsTest calls them on the release the
     * harness pins (guests v4.10.1).
     */
    public const OUTSIDE_FIXTURES = [
        'guests' => ['OCA\\Guests\\AppWhitelist', 'OCA\\Guests\\Config', 'OCA\\Guests\\GuestManager', 'OCA\\Guests\\RestrictionManager'],
        // Calendar is pinned separately from the server tree. AppointmentGateway lists the qualified releases.
        'calendar' => ['OCA\\Calendar\\Service\\Appointments\\AppointmentConfigService'],
        // Check apps are qualified independently of the Nextcloud server release.
        'customercheck' => [
            'OCA\\CustomerCheck\\Db\\ActivityMapper',
            'OCA\\CustomerCheck\\Db\\AgreementMapper',
            'OCA\\CustomerCheck\\Db\\DealMapper',
            'OCA\\CustomerCheck\\Db\\WorkspaceMapper',
            'OCA\\CustomerCheck\\Exception\\ConflictException',
            'OCA\\CustomerCheck\\Exception\\NotFoundException',
            'OCA\\CustomerCheck\\Exception\\ValidationException',
            'OCA\\CustomerCheck\\Service\\AcceptedProposalProjectLinkService',
            'OCA\\CustomerCheck\\Service\\AccessControlService',
            'OCA\\CustomerCheck\\Service\\ActivityService',
            'OCA\\CustomerCheck\\Service\\AgreementService',
            'OCA\\CustomerCheck\\Service\\CommercialDossierLinks',
            'OCA\\CustomerCheck\\Service\\CommercialProposalEvidenceService',
            'OCA\\CustomerCheck\\Service\\CommercialProposalService',
            'OCA\\CustomerCheck\\Service\\CommercialTermsService',
            'OCA\\CustomerCheck\\Service\\CompanyService',
            'OCA\\CustomerCheck\\Service\\DealService',
            'OCA\\CustomerCheck\\Service\\PersonService',
            'OCA\\CustomerCheck\\Service\\ReviewService',
            'OCA\\CustomerCheck\\Service\\SiblingCustomerWriteService',
            'OCA\\CustomerCheck\\Service\\WorkspaceAccessService',
        ],
        'projectcheck' => [
            'OCA\\ProjectCheck\\Db\\TimeEntryMapper',
            'OCA\\ProjectCheck\\Exception\\PermissionDeniedException',
            'OCA\\ProjectCheck\\Exception\\ProjectNotFoundException',
            'OCA\\ProjectCheck\\Exception\\ValidationException',
            'OCA\\ProjectCheck\\Public\\CrmCustomerWriteFacade',
            'OCA\\ProjectCheck\\Public\\CrmCustomerWriteRequest',
            'OCA\\ProjectCheck\\Service\\AccessControlService',
            'OCA\\ProjectCheck\\Service\\BudgetService',
            'OCA\\ProjectCheck\\Service\\CustomerService',
            'OCA\\ProjectCheck\\Service\\ProjectMemberHourlyRateService',
            'OCA\\ProjectCheck\\Service\\ProjectService',
            'OCA\\ProjectCheck\\Service\\TimeEntryBillingService',
            'OCA\\ProjectCheck\\Service\\TimeEntryService',
            'OCA\\ProjectCheck\\Util\\BillingStatus',
            'OCA\\ProjectCheck\\Util\\Money',
        ],
        'contractcheck' => [
            'OCA\\ContractCheck\\Db\\ContractDocumentMapper',
            'OCA\\ContractCheck\\Domain\\DateMath',
            'OCA\\ContractCheck\\Exception\\NotFoundException',
            'OCA\\ContractCheck\\Exception\\StateException',
            'OCA\\ContractCheck\\Exception\\ValidationException',
            'OCA\\ContractCheck\\Service\\AccessService',
            'OCA\\ContractCheck\\Service\\ContractBudgetDocumentLinkService',
            'OCA\\ContractCheck\\Service\\ContractService',
            'OCA\\ContractCheck\\Service\\CostService',
            'OCA\\ContractCheck\\Service\\DeadlineService',
            'OCA\\ContractCheck\\Service\\DocumentService',
            'OCA\\ContractCheck\\Service\\PartyService',
        ],
        'inventorycheck' => [
            'OCA\\InventoryCheck\\Db\\CycleCampaignMapper',
            'OCA\\InventoryCheck\\Db\\CycleLineMapper',
            'OCA\\InventoryCheck\\Db\\LocationMapper',
            'OCA\\InventoryCheck\\Db\\MovementMapper',
            'OCA\\InventoryCheck\\Db\\ReservationMapper',
            'OCA\\InventoryCheck\\Exception\\AppAccessDeniedException',
            'OCA\\InventoryCheck\\Exception\\NotFoundException',
            'OCA\\InventoryCheck\\Exception\\PermissionDeniedException',
            'OCA\\InventoryCheck\\Exception\\ValidationException',
            'OCA\\InventoryCheck\\Public\\ProcurementReceiptReadFacade',
            'OCA\\InventoryCheck\\Service\\AccessControlService',
            'OCA\\InventoryCheck\\Service\\AssetService',
            'OCA\\InventoryCheck\\Service\\BalanceService',
            'OCA\\InventoryCheck\\Service\\CodeRules',
            'OCA\\InventoryCheck\\Service\\CycleCountSemantics',
            'OCA\\InventoryCheck\\Service\\CycleCountService',
            'OCA\\InventoryCheck\\Service\\ItemService',
            'OCA\\InventoryCheck\\Service\\LoanService',
            'OCA\\InventoryCheck\\Service\\LocationService',
            'OCA\\InventoryCheck\\Service\\LotService',
            'OCA\\InventoryCheck\\Service\\LowStockService',
            'OCA\\InventoryCheck\\Service\\MovementService',
            'OCA\\InventoryCheck\\Service\\OrderSheetService',
            'OCA\\InventoryCheck\\Service\\QtyScale',
            'OCA\\InventoryCheck\\Service\\ReasonCodes',
            'OCA\\InventoryCheck\\Service\\ReservationService',
        ],
        'budgetcheck' => [
            'OCA\\BudgetCheck\\Exception\\AccessDeniedException',
            'OCA\\BudgetCheck\\Exception\\ConflictException',
            'OCA\\BudgetCheck\\Exception\\WorkspaceTypeMismatchException',
            'OCA\\BudgetCheck\\Service\\AccessControlService',
            'OCA\\BudgetCheck\\Service\\AnalyticsService',
            'OCA\\BudgetCheck\\Service\\AnnualPlanService',
            'OCA\\BudgetCheck\\Service\\BookingStatusService',
            'OCA\\BudgetCheck\\Service\\BudgetService',
            'OCA\\BudgetCheck\\Service\\CategoryService',
            'OCA\\BudgetCheck\\Service\\EconomicDocumentService',
            'OCA\\BudgetCheck\\Service\\ExpenseReimbursementLinkService',
            'OCA\\BudgetCheck\\Service\\ExpenseSplitService',
            'OCA\\BudgetCheck\\Service\\FutureCashCommitmentService',
            'OCA\\BudgetCheck\\Service\\InternalDebtService',
            'OCA\\BudgetCheck\\Service\\PayeeService',
            'OCA\\BudgetCheck\\Service\\ProcurementReceiptLinkService',
            'OCA\\BudgetCheck\\Service\\ProjectMarginReviewService',
            'OCA\\BudgetCheck\\Service\\ProjectWorkspaceLinkService',
            'OCA\\BudgetCheck\\Service\\RecurringRuleService',
            'OCA\\BudgetCheck\\Service\\SnapshotService',
            'OCA\\BudgetCheck\\Service\\StatementImportService',
            'OCA\\BudgetCheck\\Service\\SummaryService',
            'OCA\\BudgetCheck\\Service\\TransactionAttachmentService',
            'OCA\\BudgetCheck\\Service\\TransactionService',
            'OCA\\BudgetCheck\\Service\\TreasuryService',
            'OCA\\BudgetCheck\\Service\\WorkspaceRowLock',
            'OCA\\BudgetCheck\\Service\\WorkspaceService',
        ],
        'defectcheck' => [
            'OCA\\DefectCheck\\Db\\FormFieldMapper',
            'OCA\\DefectCheck\\Db\\ReportMapper',
            'OCA\\DefectCheck\\Exception\\NotFoundException',
            'OCA\\DefectCheck\\Exception\\ValidationException',
            'OCA\\DefectCheck\\Service\\AccessService',
            'OCA\\DefectCheck\\Service\\AnswerValidator',
            'OCA\\DefectCheck\\Service\\FormService',
            'OCA\\DefectCheck\\Service\\RateLimitService',
            'OCA\\DefectCheck\\Service\\SettingsService',
            'OCA\\DefectCheck\\Service\\SubmissionService',
            'OCA\\DefectCheck\\Service\\TicketcheckClient',
        ],
        'carecheck' => [
            'OCA\\CareCheck\\Db\\TaskCatalog',
            'OCA\\CareCheck\\Db\\TaskCatalogMapper',
            'OCA\\CareCheck\\Service\\AclService',
            'OCA\\CareCheck\\Service\\TourService',
        ],
        'snackcheck' => [
            'OCA\\SnackCheck\\Db\\ConsumptionLogMapper',
            'OCA\\SnackCheck\\Db\\PeriodMapper',
            'OCA\\SnackCheck\\Db\\SiteMapper',
            'OCA\\SnackCheck\\Exception\\DomainException',
            'OCA\\SnackCheck\\Service\\AccessControlService',
            'OCA\\SnackCheck\\Service\\CatalogService',
            'OCA\\SnackCheck\\Service\\ConsumptionLogService',
            'OCA\\SnackCheck\\Service\\PeriodService',
            'OCA\\SnackCheck\\Service\\RateLimitService',
        ],
        'tourcheck' => [
            'OCA\\TourCheck\\Db\\IncidentMapper',
            'OCA\\TourCheck\\Exception\\NotFoundException',
            'OCA\\TourCheck\\Service\\AccessControlService',
            'OCA\\TourCheck\\Service\\IncidentService',
            'OCA\\TourCheck\\Service\\RoundService',
            'OCA\\TourCheck\\Service\\SiteService',
        ],
        'homecheck' => [
            'OCA\\HomeCheck\\Exception\\DomainException',
            'OCA\\HomeCheck\\Service\\LayoutMerger',
            'OCA\\HomeCheck\\Service\\LayoutService',
            'OCA\\HomeCheck\\Service\\LayoutValidator',
            'OCA\\HomeCheck\\Service\\LayoutWriteGuard',
        ],
        'audiocheck' => [
            'OCA\\AudioCheck\\Exception\\NotFoundException',
            'OCA\\AudioCheck\\Exception\\ValidationException',
            'OCA\\AudioCheck\\Service\\AccessControlService',
            'OCA\\AudioCheck\\Service\\FileAccessService',
            'OCA\\AudioCheck\\Service\\LibraryService',
            'OCA\\AudioCheck\\Service\\PlaylistService',
        ],
        'surveycheck' => [
            'OCA\\SurveyCheck\\Db\\QuestionMapper',
            'OCA\\SurveyCheck\\Service\\ResultsService',
            'OCA\\SurveyCheck\\Service\\RoleService',
            'OCA\\SurveyCheck\\Service\\SanitizeService',
            'OCA\\SurveyCheck\\Service\\SurveyService',
        ],
        'logcheck' => [
            'OCA\\LogCheck\\Service\\AccessService',
            'OCA\\LogCheck\\Service\\AccumulatorStore',
            'OCA\\LogCheck\\Service\\SettingsService',
            'OCA\\LogCheck\\Service\\StatusService',
        ],
        'kanzleicheck' => [
            'OCA\\KanzleiCheck\\Db\\ContactMapper',
            'OCA\\KanzleiCheck\\Db\\DocRequestMapper',
            'OCA\\KanzleiCheck\\Db\\OrgMapper',
            'OCA\\KanzleiCheck\\Service\\AccessDoorService',
            'OCA\\KanzleiCheck\\Service\\RequestService',
        ],
        'bookingcheck' => [
            'OCA\\BookingCheck\\Db\\EventMapper',
            'OCA\\BookingCheck\\Db\\Offering',
            'OCA\\BookingCheck\\Db\\OfferingMapper',
            'OCA\\BookingCheck\\Db\\WaitlistEntryMapper',
            'OCA\\BookingCheck\\Service\\AccessControlService',
            'OCA\\BookingCheck\\Service\\AuditService',
            'OCA\\BookingCheck\\Service\\LicenseService',
            'OCA\\BookingCheck\\Service\\ReservationService',
            'OCA\\BookingCheck\\Service\\WaitlistService',
        ],
        'nachweischeck' => [
            'OCA\\NachweisCheck\\Db\\ProjectMemberMapper',
            'OCA\\NachweisCheck\\Db\\ReceiptMapper',
            'OCA\\NachweisCheck\\Db\\WorkPackageMapper',
            'OCA\\NachweisCheck\\Exception\\ForbiddenException',
            'OCA\\NachweisCheck\\Exception\\NotFoundException',
            'OCA\\NachweisCheck\\Service\\DeadlineService',
            'OCA\\NachweisCheck\\Service\\FinplanService',
            'OCA\\NachweisCheck\\Service\\PermissionService',
            'OCA\\NachweisCheck\\Service\\ProjectService',
            'OCA\\NachweisCheck\\Service\\ReadinessService',
            'OCA\\NachweisCheck\\Service\\ReceiptService',
            'OCA\\NachweisCheck\\Service\\TimeEntryService',
            'OCA\\NachweisCheck\\Service\\WorkPackageService',
        ],
        'dutycheck' => [
            'OCA\\DutyCheck\\Service\\AccessControlService',
            'OCA\\DutyCheck\\Service\\PlannerLocationScopeService',
            'OCA\\DutyCheck\\Service\\RosterService',
        ],
        'expensecheck' => [
            'OCA\\ExpenseCheck\\Db\\AttachmentMapper',
            'OCA\\ExpenseCheck\\Db\\ClaimLineMapper',
            'OCA\\ExpenseCheck\\Db\\ClaimMapper',
            'OCA\\ExpenseCheck\\Db\\SettlementRowMapper',
            'OCA\\ExpenseCheck\\Public\\ExpProjectAllocationTotalsReadFacade',
            'OCA\\ExpenseCheck\\Service\\AccessControlService',
            'OCA\\ExpenseCheck\\Service\\AttachmentService',
            'OCA\\ExpenseCheck\\Service\\ClaimLifecycleService',
            'OCA\\ExpenseCheck\\Service\\SettingsService',
        ],
        'ticketcheck' => [
            'OCA\\Ticketcheck\\Db\\CommentMapper',
            'OCA\\Ticketcheck\\Db\\HelpdeskCustomerMapper',
            'OCA\\Ticketcheck\\Db\\TicketMapper',
            'OCA\\Ticketcheck\\Service\\ActivityEventService',
            'OCA\\Ticketcheck\\Service\\PermissionService',
            'OCA\\Ticketcheck\\Service\\TicketService',
            'OCA\\Ticketcheck\\Service\\UserValidationService',
        ],
        'arbeitszeitcheck' => [
            'OCA\\ArbeitszeitCheck\\Db\\AuditLogMapper',
            'OCA\\ArbeitszeitCheck\\Db\\TimeEntry',
            'OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper',
            'OCA\\ArbeitszeitCheck\\Service\\AbsenceService',
            'OCA\\ArbeitszeitCheck\\Service\\ComplianceService',
            'OCA\\ArbeitszeitCheck\\Service\\LicenseService',
            'OCA\\ArbeitszeitCheck\\Service\\MobileSeatService',
            'OCA\\ArbeitszeitCheck\\Service\\MonthClosureGuard',
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService',
            'OCA\\ArbeitszeitCheck\\Service\\TeamResolverService',
            'OCA\\ArbeitszeitCheck\\Service\\TimeCaptureMethodService',
            'OCA\\ArbeitszeitCheck\\Service\\TimeEntryCorrectionService',
            'OCA\\ArbeitszeitCheck\\Service\\TimeTrackingService',
            'OCA\\ArbeitszeitCheck\\Service\\TimeZoneService',
            'OCA\\ArbeitszeitCheck\\Service\\UserWorkLocationService',
            'OCA\\ArbeitszeitCheck\\Support\\LaborLawProfileFactory',
        ],
        'maintenancecheck' => [
            'OCA\\MaintenanceCheck\\Db\\CustomerMapper',
            'OCA\\MaintenanceCheck\\Db\\WorkOrderMapper',
            'OCA\\MaintenanceCheck\\Exception\\AppAccessDeniedException',
            'OCA\\MaintenanceCheck\\Exception\\NotFoundException',
            'OCA\\MaintenanceCheck\\Exception\\PermissionDeniedException',
            'OCA\\MaintenanceCheck\\Exception\\ValidationException',
            'OCA\\MaintenanceCheck\\Service\\AccessControlService',
            'OCA\\MaintenanceCheck\\Service\\WoChecklistService',
            'OCA\\MaintenanceCheck\\Service\\WoEvidenceService',
            'OCA\\MaintenanceCheck\\Service\\WorkOrderAccessPolicy',
            'OCA\\MaintenanceCheck\\Service\\WorkOrderService',
        ],
    ];

    /**
     * Classes the fixtures carry although lib/ never names them: objects the app only receives (a Talk participant,
     * a metadata set, the log writer ILogFactory::get() returns) and the Nextcloud plugin whose listener
     * {@see \OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavDispatcher} detaches.
     */
    public const EXTRA_CLASSES = [
        'OCP\\User\\Events\\BeforeUserCreatedEvent',
        'OCA\\Mail\\Account',
        'OCA\\Mail\\Db\\MailAccount',
        'OCA\\Mail\\Attachment',
        'OCA\\Mail\\Db\\LocalAttachment',
        'OCA\\Mail\\Db\\Recipient',
        'OCA\\Mail\\Db\\Mailbox',
        'OCA\\Mail\\Db\\Tag',
        'OCA\\Circles\\Model\\Circle',
        'OCA\\Talk\\Participant',
        'OCA\\Circles\\Model\\Probes\\CircleProbe',
        'OCA\\Circles\\Model\\Probes\\DataProbe',
        'OCP\\FilesMetadata\\Model\\IFilesMetadata',
        'OCA\\DAV\\CalDAV\\Schedule\\Plugin',
        'OCP\\Log\\IWriter',
    ];

    /**
     * Calls whose arguments are positional and unchecked by any type, with the parameters the app fills in order.
     * Every declared release must have these names at these positions and nothing else required after them.
     *
     * @var array<string, list<string>>
     */
    public const POSITIONAL = [
        'OCA\\Mail\\Service\\UserPreferenceService::getPreference' => ['userId', 'key', 'default'],
        'OCA\\Mail\\Db\\TagMapper::getAllTagsForUser' => ['userId'],
        'OCA\\Mail\\Db\\TagMapper::getTagForUser' => ['id','userId'],
        'OCA\\Mail\\Db\\TagMapper::__construct' => ['db','l10n'],
        'OCA\\Mail\\IMAP\\ImapFlag::create' => ['label'],
        'OCA\\Deck\\Db\\LabelMapper::findAssignedLabelsForCards' => ['cardIds', 'limit', 'offset'],
        'OCA\\Deck\\Service\\CommentService::list' => ['cardId', 'limit', 'offset'],
        'OCA\\Deck\\Service\\CommentService::create' => ['cardId', 'message'],
        'OCA\\Mail\\Service\\MailManager::getThread' => ['account', 'threadRootId'],
        'OCA\\Mail\\Service\\DraftsService::getMessage' => ['id', 'userId'],
        'OCA\\Mail\\Service\\DraftsService::saveMessage' => ['account', 'message', 'to', 'cc', 'bcc', 'attachments'],
        'OCA\\Mail\\Service\\DraftsService::updateMessage' => ['account', 'message', 'to', 'cc', 'bcc', 'attachments'],
        'OCA\\Mail\\Service\\DraftsService::deleteMessage' => ['userId', 'message'],
        'OCA\\Mail\\Db\\LocalMessageMapper::getAllForUser' => ['userId', 'type'],
        'OCA\\Mail\\IMAP\\MessageMapper::getAttachments' => ['client', 'mailbox', 'uid', 'userId'],
        'OCA\\Forms\\Controller\\ApiController::getForm' => ['formId'],
        'OCA\\Forms\\Controller\\ApiController::getQuestion' => ['formId', 'questionId'],
        'OCA\\Forms\\Controller\\ApiController::getSubmission' => ['formId', 'submissionId'],
        'OCA\\Forms\\Controller\\ApiController::getForms' => ['type'],
        'OCA\\Forms\\Controller\\ApiController::newForm' => ['fromId'],
        'OCA\\Forms\\Controller\\ApiController::updateForm' => ['formId', 'keyValuePairs'],
        'OCA\\Forms\\Controller\\ApiController::deleteForm' => ['formId'],
        'OCA\\Forms\\Controller\\ApiController::newQuestion' => ['formId', 'type', 'subtype', 'text', 'fromId', 'position'],
        'OCA\\Forms\\Controller\\ApiController::updateQuestion' => ['formId', 'questionId', 'keyValuePairs'],
        'OCA\\Forms\\Controller\\ApiController::deleteQuestion' => ['formId', 'questionId'],
        'OCA\\Forms\\Controller\\ApiController::reorderQuestions' => ['formId', 'newOrder'],
        'OCA\\Forms\\Controller\\ApiController::newOption' => ['formId', 'questionId', 'optionTexts', 'optionType'],
        'OCA\\Forms\\Controller\\ApiController::updateOption' => ['formId', 'questionId', 'optionId', 'keyValuePairs'],
        'OCA\\Forms\\Controller\\ApiController::deleteOption' => ['formId', 'questionId', 'optionId'],
        'OCA\\Forms\\Controller\\ApiController::reorderOptions' => ['formId', 'questionId', 'newOrder', 'optionType'],
        'OCA\\Forms\\Controller\\ShareApiController::newShare' => ['formId', 'shareType', 'shareWith', 'permissions'],
        'OCA\\Forms\\Controller\\ShareApiController::deleteShare' => ['formId', 'shareId'],
        'OCA\\Forms\\Db\\FormMapper::findAllByOwnerId' => ['ownerId'],
        'OCA\\Forms\\Service\\FormsService::getSharedForms' => ['user'],
        'OCA\\Forms\\Service\\FormsService::getPermissions' => ['form'],
        'OCA\\Forms\\Service\\FormsService::getFormIfAllowed' => ['formId', 'permissions'],
        'OCA\\Forms\\Service\\FormsService::getForm' => ['form'],
        'OCA\\Forms\\Service\\FormsService::getQuestions' => ['formId'],
        'OCA\\Forms\\Service\\SubmissionService::getSubmissions' => ['formId', 'userId', 'query', 'limit', 'offset'],
        'OCA\\Talk\\Service\\ParticipantService::getParticipantsForRoom' => ['room'],
        'OCA\\Mail\\Db\\MessageMapper::findIdsByQuery' => ['mailbox', 'query', 'sortOrder', 'limit', 'uids'],
        'OCA\\Mail\\Db\\MessageMapper::findByIds' => ['userId', 'ids', 'sortOrder'],
        'OCA\\Mail\\Service\\MailManager::getMessage' => ['uid', 'id'],
        'OCA\\Mail\\Service\\MailManager::getMailbox' => ['uid', 'id'],
        'OCA\\Mail\\Service\\MailManager::getImapMessage' => ['client', 'account', 'mailbox', 'uid', 'loadBody'],
        'OCA\\Mail\\IMAP\\IMAPClientFactory::getClient' => ['account'],
        'OCA\\Mail\\Service\\AccountService::findByUserId' => ['currentUserId'],
        'OCA\\Mail\\Service\\AccountService::find' => ['userId', 'id'],
        'OCA\\Mail\\Db\\MailboxMapper::findAll' => ['account'],
        'OCA\\Mail\\Account::getId' => [],
        'OCA\\Mail\\Account::getName' => [],
        'OCA\\Mail\\Account::getEmail' => [],
        'OCA\\Mail\\Account::getUserId' => [],
        'OCA\\Deck\\Db\\BoardMapper::find' => ['id','withLabels','withAcl','allowDeleted'],
        'OCA\\Deck\\Service\\BoardService::isArchived' => ['mapper', 'id'],
        'OCA\\Deck\\Db\\BoardMapper::flushCache' => ['boardId','userId'],
        'OCP\\IGroup::count' => [],
        // BoardRecipientResolver authorizes the source before DeckRecipientDirectory reads complete native ACLs/readers.
        'OCA\\Deck\\Db\\AclMapper::findAll' => ['boardId'],
        'OCA\\Deck\\Service\\CirclesService::getCircle' => ['circleId'],
        'OCA\\Circles\\Model\\Circle::getInheritedMembers' => ['detailed'],
        'OCA\\Circles\\Model\\Circle::isLocal' => [],
        'OCA\\Circles\\Model\\Circle::getSingleId' => [],
        'OCA\\Circles\\Model\\Member::getUserId' => [],
        'OCA\\Circles\\Model\\Member::getSingleId' => [],
        'OCA\\Circles\\Model\\Member::getBasedOn' => [],
        'OCA\\Circles\\Model\\Member::getUserType' => [],
        'OCA\\Circles\\Model\\Member::getLevel' => [],
        'OCA\\Circles\\Model\\Member::isLocal' => [],
        'OCA\\Deck\\Service\\CirclesService::isCirclesEnabled' => [],
        'OCA\\Circles\\CirclesManager::stopSession' => [],
        'OCA\\Deck\\Db\\LabelMapper::findAll' => ['boardId', 'limit', 'offset'],
        'OCA\\Deck\\Service\\CardService::assignLabel' => ['cardId', 'labelId'],
        'OCA\\Deck\\Service\\CardService::removeLabel' => ['cardId', 'labelId'],
        'OCA\\Deck\\Service\\CardService::assignDependentCard' => ['cardId', 'dependentCardId'],
        'OCA\\Deck\\Service\\CardService::removeDependentCard' => ['cardId', 'dependentCardId'],
        'OCA\\Deck\\Db\\CardMapper::findDependenciesForCards' => ['cardIds'],
        'OCA\\Deck\\Service\\AttachmentService::delete' => ['cardId', 'attachmentId', 'type'],
        'OCA\\Deck\\Sharing\\DeckShareProvider::getSharedWithByType' => ['cardId', 'shareType', 'limit', 'offset'],
        'OCA\\Deck\\Sharing\\DeckShareProvider::getShareById' => ['id'],
        'OCA\\Deck\\Sharing\\DeckShareProvider::getSharesByPath' => ['path'],
        // Talk, held untyped by OCA\Mcp\Modules\Talk.
        'OCA\\Talk\\Manager::getRoomForUserByToken' => ['token', 'userId'],
        'OCA\\Talk\\Manager::getRoomsForUser' => ['userId'],
        'OCA\\Talk\\Service\\ParticipantService::getParticipant' => ['room', 'userId', 'sessionId'],
        'OCA\\Talk\\Service\\ParticipantService::ensureOneToOneRoomIsFilled' => ['room'],
        'OCA\\Talk\\Service\\ParticipantService::addUsers' => ['room', 'participants', 'addedBy'],
        'OCA\\Talk\\Chat\\ChatManager::sendMessage' => ['chat', 'participant', 'actorType', 'actorId', 'message', 'creationDateTime', 'replyTo'],
        'OCA\\Talk\\Chat\\ChatManager::addSystemMessage' => ['chat', 'participant', 'actorType', 'actorId', 'message', 'creationDateTime', 'sendNotifications'],
        'OCA\\Talk\\Chat\\ChatManager::getParentComment' => ['chat', 'parentId'],
        'OCA\\Talk\\Chat\\ChatManager::getComment' => ['chat', 'messageId'],
        'OCA\\Talk\\Chat\\ChatManager::getHistory' => ['chat', 'offset', 'limit', 'includeLastKnown'],
        'OCA\\Talk\\Chat\\ChatManager::searchForObjectsWithFilters' => ['search', 'objectIds', 'verbs', 'since', 'until', 'actorType', 'actorId', 'offset', 'limit'],
        'OCA\\Talk\\Chat\\CommentsManager::getCommentsWithVerbForObjectSinceComment' => ['objectType', 'objectId', 'verbs', 'lastKnownCommentId', 'sortDirection', 'limit', 'includeLastKnown'],
        'OCA\\Talk\\Service\\RoomService::createConversation' => ['type', 'name', 'owner'],
        'OCA\\Talk\\Service\\RoomService::createOneToOneConversation' => ['actor', 'targetUser'],
        'OCA\\Talk\\Room::getDisplayName' => ['userId', 'forceName'],
        'OCA\\Talk\\Room::getToken' => [],
        'OCA\\Talk\\Room::getType' => [],
        'OCA\\Talk\\Room::getReadOnly' => [],
        'OCA\\Talk\\Room::getLobbyState' => [],
        'OCA\\Talk\\Room::getLastActivity' => [],
        'OCA\\Talk\\Room::isFederatedConversation' => [],
        'OCA\\Talk\\Participant::getPermissions' => [],
        'OCA\\Talk\\Participant::getAttendee' => [],
        'OCA\\Talk\\Model\\Attendee::getParticipantType' => [],
        'OCA\\Talk\\Model\\Attendee::getUnreadMessages' => [],
        'OCA\\Talk\\Model\\Attendee::isArchived' => [],
        // Deck, resolved by class name in the capability providers in AppInfo\Application.
        'OCA\\Deck\\Service\\AssignmentService::assignUser' => ['cardId', 'userId'],
        'OCA\\Deck\\Service\\AssignmentService::unassignUser' => ['cardId', 'userId'],
        'OCA\\Deck\\Service\\BoardService::create' => ['title', 'userId', 'color'],
        'OCA\\Deck\\Service\\BoardService::delete' => ['id'],
        'OCA\\Deck\\Service\\BoardService::deleteUndo' => ['id'],
        'OCA\\Deck\\Service\\BoardService::find' => ['boardId', 'fullDetails', 'allowDeleted'],
        'OCA\\Deck\\Service\\BoardService::findAll' => ['since', 'fullDetails', 'includeArchived'],
        'OCA\\Deck\\Service\\BoardService::setUserId' => ['userId'],
        'OCA\\Deck\\Service\\CardService::create' => ['title', 'stackId', 'type', 'order', 'owner', 'description', 'duedate'],
        'OCA\\Deck\\Service\\CardService::delete' => ['id'],
        'OCA\\Deck\\Service\\CardService::find' => ['cardId'],
        'OCA\\Deck\\Service\\CardService::reorder' => ['id', 'stackId', 'order'],
        'OCA\\Deck\\Service\\CardService::update' => ['id', 'title', 'stackId', 'type', 'owner', 'description', 'order', 'duedate', 'deletedAt', 'archived', 'done'],
        'OCA\\Deck\\Service\\PermissionService::checkPermission' => ['mapper', 'id', 'permission', 'userId', 'allowDeletedCard'],
        'OCA\\Deck\\Service\\PermissionService::getPermissions' => ['boardId', 'userId'],
        'OCA\\Deck\\Service\\StackService::create' => ['title', 'boardId', 'order'],
        'OCA\\Deck\\Service\\StackService::delete' => ['id'],
        'OCA\\Deck\\Service\\StackService::findAll' => ['boardId'],
        'OCA\\Deck\\Service\\StackService::update' => ['id', 'title', 'boardId', 'order', 'deletedAt'],
        'OCA\\Deck\\Db\\StackMapper::findAll' => ['boardId'],
        'OCA\\Deck\\Db\\StackMapper::findBoardId' => ['id'],
        'OCA\\Deck\\Db\\StackMapper::findDeleted' => ['boardId'],
        'OCA\\Deck\\Db\\CardMapper::find' => ['id', 'enhance'],
        'OCA\\Deck\\Db\\CardMapper::findAll' => ['stackId', 'limit', 'offset'],
        'OCA\\Deck\\Db\\CardMapper::findAllArchived' => ['stackId'],
        'OCA\\Deck\\Db\\CardMapper::findBoardId' => ['id'],
        'OCA\\Deck\\Db\\BoardMapper::findAllByOwner' => ['userId'],
        'OCA\\Deck\\Db\\AssignmentMapper::findIn' => ['cardIds'],
        // DAV, built or resolved by class name.
        'OCA\\DAV\\CalDAV\\Auth\\CustomPrincipalPlugin::setCurrentPrincipal' => ['currentPrincipal'],
        'OCA\\DAV\\AppInfo\\PluginManager::__construct' => ['container', 'appManager'],
        'OCA\\DAV\\CalDAV\\EmbeddedCalDavServer::__construct' => ['public'],
        'OCA\\DAV\\CalDAV\\EmbeddedCalDavServer::getServer' => [],
        'OCA\\DAV\\CalDAV\\InvitationResponse\\InvitationResponseServer::__construct' => ['public'],
        'OCA\\DAV\\CalDAV\\InvitationResponse\\InvitationResponseServer::getServer' => [],
        'OCA\\DAV\\CalDAV\\Schedule\\Plugin::beforeUnbind' => ['path'],
        // Password events, built with arguments by position; 35 marks the password #[SensitiveParameter].
        'OCP\\Security\\Events\\GenerateSecurePasswordEvent::__construct' => ['context'],
        'OCP\\Security\\Events\\ValidatePasswordPolicyEvent::__construct' => ['password', 'context'],
        // Files versions and metadata, resolved by class name.
        'OCA\\Files_Versions\\Versions\\IVersionManager::getVersionsForFile' => ['user', 'file'],
        'OCA\\Files_Versions\\Versions\\IVersionManager::read' => ['version'],
        'OCA\\Files_Versions\\Versions\\IVersionManager::rollback' => ['version'],
        'OCP\\FilesMetadata\\IFilesMetadataManager::getMetadata' => ['fileId', 'generate'],
        'OCP\\FilesMetadata\\Model\\IFilesMetadata::hasKey' => ['needle'],
        'OCP\\FilesMetadata\\Model\\IFilesMetadata::getArray' => ['key'],
        'OCP\\FilesMetadata\\Model\\IFilesMetadata::getString' => ['key'],
    ];

    /**
     * Parameters after the ones {@see self::POSITIONAL} passes, reviewed one by one: each is left to its default, and
     * the reason says why that default is what the app wants. A trailing parameter missing here fails the contract,
     * optional or not, because a default can still change the outcome: Deck 1.18 appended `startdate` and `color` to
     * `CardService::update()` and clears both when they are left out.
     *
     * @var array<string, array<string, string>> "Class::method" => parameter => why its default is right
     */
    public const REVIEWED_TRAILING = [
        'OCA\\Mail\\IMAP\\MessageMapper::getAttachments' => ['attachmentIds' => 'Empty list: retrieve all parts only after the complete message size and UID generation were checked'],
        'OCA\\Talk\\Chat\\CommentsManager::getCommentsWithVerbForObjectSinceComment' => ['topmostParentId' => 'Empty string: context is from the same authorized room, without restricting a thread'],
        'OCA\\Deck\\Service\\CommentService::create' => ['replyTo' => 'The native default posts a top-level comment on the requested card'],
        'OCA\\Forms\\Db\\FormMapper::findAllByOwnerId' => ['queryTerm' => 'No title filter for listing owned forms'],
        'OCA\\Forms\\Service\\FormsService::getSharedForms' => ['filterShown' => 'List only forms visible in the native sidebar'],
        'OCA\\Mail\\Db\\MessageMapper::findByIds' => ['orderBy' => 'Default sent date ordering of cached messages'],
        'OCA\\Mail\\IMAP\\IMAPClientFactory::getClient' => ['useCache' => 'Use the account client with native cache settings'],
        'OCP\\IGroup::count' => ['search' => '"": estimate the entire group; false/zero/subcounts do not replace post-load limits'],
        'OCA\\Deck\\Db\\AclMapper::findAll' => [
            'limit' => 'null: complete authorized board ACLs, bounded after loading',
            'offset' => 'null: every row, never a partial page',
        ],
        'OCA\\Circles\\Model\\Circle::getInheritedMembers' => [
            'remote' => 'false: native local inheritance; any returned effective non-local identity refuses',
        ],

        'OCA\\Deck\\Sharing\\DeckShareProvider::getShareById' => ['recipientId' => 'Optional native recipient filter remains null; exact type/card binding is checked separately.'],
        'OCA\\Talk\\Manager::getRoomForUserByToken' => [
            'sessionId' => 'null: the module reads no session, it never joins the room',
            'includeLastMessage' => 'false: the last message is not part of what the module answers',
            'isSIPBridgeRequest' => 'false: the caller is a user, not the SIP bridge',
        ],
        'OCA\\Talk\\Manager::getRoomsForUser' => [
            'sessionIds' => '[]: no session is joined',
            'includeLastMessage' => 'false: the listing reads the last activity, not the last message',
        ],
        'OCA\\Talk\\Service\\ParticipantService::ensureOneToOneRoomIsFilled' => [
            'enforceUserId' => 'null: every member named by the one-to-one room is restored, as ChatController does before sending (sendMessage and shareObjectToChat)',
        ],
        'OCA\\Talk\\Service\\ParticipantService::addUsers' => [
            'bansAlreadyChecked' => 'false: Talk checks the bans itself',
        ],
        'OCA\\Talk\\Chat\\ChatManager::sendMessage' => [
            'referenceId' => "'': the module sends no client reference id",
            'silent' => 'false: a message the user confirmed notifies like any other',
            'rateLimitGuestMentions' => 'true: Talk keeps its rate limit',
            'threadId' => '0 (Talk 22+): the message goes to the main conversation',
            'threadTitle' => "'' (Talk 23+): no thread is created",
            'fromScheduledMessage' => 'false (Talk 23+): the message is sent now',
            'verb' => 'VERB_MESSAGE (Talk 24+): an ordinary message, not a private reply',
            'extraMetaData' => '[] (Talk 24+): no extra metadata',
        ],
        'OCA\\Talk\\Chat\\ChatManager::addSystemMessage' => [
            'referenceId' => 'null: no client reference id',
            'replyTo' => 'null: a system message replies to nothing',
            'shouldSkipLastMessageUpdate' => 'false: the system message is the last activity, as in Talk',
            'silent' => 'false: notifies as Talk does',
            'threadId' => '0 (Talk 22+): main conversation',
        ],
        'OCA\\Talk\\Chat\\ChatManager::getHistory' => [
            'threadId' => '0 (Talk 22+): the history of the whole conversation',
        ],
        'OCA\\Talk\\Service\\RoomService::createConversation' => [
            'objectType' => "'': a plain group conversation, attached to no object",
            'objectId' => "'': same",
            'password' => "'': only public rooms take a password; the module creates group rooms",
            'readOnly' => 'READ_WRITE: members can write',
            'listable' => 'LISTABLE_NONE: not listed, as the Talk UI creates a group room',
            'messageExpiration' => '0: messages do not expire',
            'lobbyState' => 'LOBBY_NONE: no lobby',
            'lobbyTimer' => 'null: no lobby timer',
            'sipEnabled' => 'SIP_DISABLED: no dial-in',
            'permissions' => 'PERMISSIONS_DEFAULT: Talk\'s default permissions',
            'recordingConsent' => 'CONSENT_REQUIRED_NO: Talk\'s default',
            'mentionPermissions' => 'MENTION_PERMISSIONS_EVERYONE: Talk\'s default',
            'description' => "'': no description",
            'emoji' => 'null: no avatar emoji',
            'avatarColor' => 'null: no avatar colour',
            'attributes' => 'RoomAttributes::NONE (Talk 24+): a plain room',
            'allowInternalTypes' => 'true: Talk\'s default; the module only asks for the group type',
        ],
        'OCA\\Talk\\Room::getLobbyState' => [
            'validateTime' => 'true (up to Talk 23): the expired timer opens the lobby, what Talk 24 does in RoomService::validateLobbyTimer()',
        ],
        'OCA\\Deck\\Service\\AssignmentService::assignUser' => [
            'type' => 'TYPE_USER: the module assigns users only',
        ],
        'OCA\\Deck\\Service\\AssignmentService::unassignUser' => [
            'type' => '0, the user type: the module unassigns users only',
        ],
        'OCA\\Deck\\Service\\CardService::create' => [
            'startdate' => 'null (Deck 1.18+): a new card has no start date',
            'color' => 'null (Deck 1.18+): a new card has no colour',
        ],
        'OCA\\Deck\\Service\\CardService::update' => [
            'startdate' => 'not left to its default: CardUpdateArguments::fieldsAfterDone() sends the current value back (Deck 1.18+ clears it otherwise)',
            'color' => 'not left to its default: CardUpdateArguments::fieldsAfterDone() sends the current value back, typed per release',
        ],
        'OCA\\Deck\\Service\\PermissionService::checkPermission' => [
            'allowDeletedBoard' => 'false (Deck 1.17+): a deleted board refuses, as the module wants',
        ],
        'OCA\\Deck\\Service\\PermissionService::getPermissions' => [
            'allowDeleted' => 'false (Deck 1.17+): no permission on a deleted board',
        ],
        'OCA\\Deck\\Service\\StackService::findAll' => [
            'since' => '-1: no change-tracking filter',
        ],
        'OCA\\Deck\\Db\\StackMapper::findAll' => [
            'limit' => 'null: every stack of the board',
            'offset' => '0: from the first one',
        ],
        'OCA\\Deck\\Db\\StackMapper::findDeleted' => [
            'limit' => 'null: every deleted stack',
            'offset' => '0: from the first one',
        ],
        'OCA\\Deck\\Db\\CardMapper::findAll' => [
            'since' => '-1: no change-tracking filter',
        ],
        'OCA\\Deck\\Db\\CardMapper::findAllArchived' => [
            'limit' => 'null: every archived card of the stack',
            'offset' => 'null: from the first one',
        ],
        'OCA\\Deck\\Db\\BoardMapper::findAllByOwner' => [
            'limit' => 'null: every board the user owns',
            'offset' => 'null: from the first one',
        ],
    ];

    /**
     * Parameters of {@see self::POSITIONAL} and {@see self::REVIEWED_TRAILING} whose declared type differs between
     * covered majors, with how the app copes. An untyped parameter (Deck up to 1.16) accepts anything, so only
     * releases that declare a type are compared.
     *
     * @var array<string, array<string, string>> "Class::method" => parameter => how the app handles each type
     */
    public const REVIEWED_TYPE_CHANGES = [
        'OCA\\Deck\\Service\\CommentService::list' => ['cardId' => 'Deck 1.15/1.16 require a string id; later releases require an integer'],
        'OCA\\Deck\\Service\\CommentService::create' => ['replyTo' => 'Deck changed the optional parent from string to integer. MCP omits it in both versions.'],
        'OCA\\Deck\\Service\\CardService::update' => [
            'color' => '?string in Deck 1.18, ?OptionalNullableValue in 1.19: CardUpdateArguments::fieldsAfterDone() reads the type and wraps the colour when asked',
        ],
    ];

    /** Constants the app reads by name from classes it holds untyped. */
    public const CONSTANTS = [
        'OCA\\Talk\\Model\\Attendee' => ['ACTOR_USERS', 'PERMISSIONS_CHAT', 'PERMISSIONS_LOBBY_IGNORE'],
        'OCA\\Talk\\Room' => ['READ_ONLY', 'TYPE_CHANGELOG', 'TYPE_GROUP'],
        'OCA\\Talk\\Webinary' => ['LOBBY_NONE'],
        'OCA\\DAV\\CalDAV\\CalDavBackend' => ['CALENDAR_TYPE_CALENDAR'],
    ];

    /**
     * APIs a declared release does not have, the majors that lack them, the fallback those majors use instead and the
     * class that chooses. The test checks all three, so a gap can neither appear nor close unnoticed.
     *
     * A method name the scanner also sees on another object lists those files in `elsewhere`, with the call it really is.
     *
     * @var array<string, array{missing: list<string>, fallback: string, by: string, elsewhere?: array<string, string>}>
     */
    public const VERSION_GATED = [
        'OCA\\DAV\\CalDAV\\CalDavBackend::getDeletedCalendarObjectByIdForPrincipal' => ['missing'=>['31','32','33'],'fallback'=>'OCA\\DAV\\CalDAV\\CalDavBackend::getDeletedCalendarObjectsByPrincipal','by'=>\OCA\Mcp\Platform\Dav\CalDav\DavReadStore::class],
        'OCA\\Mail\\Sync\\CacheSnapshot' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedMailboxRefresh' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        // Custom dependency, absent from every pinned stock Mail. Fingerprints admit the separately tested native artifact.
        'OCA\\Mail\\Db\\ExactTagAssociations' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Transmission\\BeforeWireBlock' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\DeliveryAuthorization' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::loadApp','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedDelivery' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedSnooze' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedSieveSettings' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedSignatureMode' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\SentCopyRepair' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Exception\\ContentCommitUnknown' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedContentReader' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedDraftImport' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedDraftSearch' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Service\\GuardedBodyIndex' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Db\\BoundedMailMetadata' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCP\\App\\IAppManager::isEnabledForUser','by'=>\OCA\Mcp\Modules\Mail\Integration\MailServices::class],
        'OCA\\Mail\\Db\\Message::getTagCacheGeneration' => ['missing'=>['31','32','33','34','35'],'fallback'=>'OCA\\Mail\\Db\\Mailbox::getSyncNewToken','by'=>\OCA\Mcp\Modules\Mail\Integration\MailTagTarget::class],
        'OCA\\Mail\\Service\\GuardedMailboxMutations' => [
            'missing' => ['31','32','33','34','35'],
            'fallback' => 'OCP\\App\\IAppManager::isEnabledForUser',
            'by' => \OCA\Mcp\Modules\Mail\Integration\MailServices::class,
        ],
        'OCA\\Mail\\Service\\GuardedMessageMutations' => [
            'missing' => ['31','32','33','34','35'],
            'fallback' => 'OCP\\App\\IAppManager::isEnabledForUser',
            'by' => \OCA\Mcp\Modules\Mail\Integration\MailServices::class,
        ],
        'OCA\\Mail\\Service\\Search\\SearchQuery::setThreaded' => [
            'missing' => ['31', '32'],
            'fallback' => 'OCA\\Mail\\Db\\MessageMapper::findIdsByQuery',
            'by' => \OCA\Mcp\Modules\Mail\Search\MailSearchCriteria::class,
        ],
        'OCA\\Deck\\Db\\CardMapper::findDependenciesForCards' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Db\\Card::getId',
            'by' => \OCA\Mcp\Modules\Deck\Dependencies\NativeDependencies::class,
        ],
        'OCA\\Deck\\Service\\CardService::assignDependentCard' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Db\\Card::getId',
            'by' => \OCA\Mcp\Modules\Deck\Dependencies\NativeDependencies::class,
        ],
        'OCA\\Deck\\Service\\CardService::removeDependentCard' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Db\\Card::getId',
            'by' => \OCA\Mcp\Modules\Deck\Dependencies\NativeDependencies::class,
        ],
        'OCA\\Deck\\Db\\Card::getDependentCards' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Db\\Card::getId',
            'by' => \OCA\Mcp\Modules\Deck\Reading\CardReferenceFilter::class,
        ],
        'OCA\\Deck\\Db\\Card::setDependentCards' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Db\\Card::getId',
            'by' => \OCA\Mcp\Modules\Deck\Reading\CardReferenceFilter::class,
        ],

        'OCA\\DAV\\CalDAV\\EmbeddedCalDavServer' => [
            'missing' => ['31'],
            'fallback' => 'OCA\\DAV\\CalDAV\\InvitationResponse\\InvitationResponseServer',
            'by' => \OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavServerFactory::class,
        ],
        'OCA\\Circles\\CirclesManager::probeCircle' => [
            'missing' => ['31', '32'],
            'fallback' => 'OCP\\App\\IAppManager::isEnabledForUser',
            'by' => \OCA\Mcp\Modules\People\Circles\CirclesDirectory::class,
        ],
        'OCP\\App\\IAppManager::isEnabledForAnyone' => [
            'missing' => ['31'],
            'fallback' => 'OCP\\App\\IAppManager::isInstalled',
            'by' => \OCA\Mcp\Access\AppAvailability\AppEnablement::class,
        ],
        'OCA\\Deck\\Db\\CardMapper::findAllForStacks' => [
            'missing' => ['31', '32'],
            'fallback' => 'OCA\\Deck\\Db\\CardMapper::findAll',
            'by' => \OCA\Mcp\Modules\Deck\Followup\FollowupQuery::class,
        ],
        // Deck 1.18 (Nextcloud 34) gave cards a start date and a colour, and CardService::update() clears both when they
        // are left out. Up to 1.17 the update ends at `done`, so there is nothing to send back.
        'OCA\\Deck\\Db\\Card::getStartdate' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Service\\CardService::update',
            'by' => \OCA\Mcp\Modules\Deck\Cards\CardUpdateArguments::class,
        ],
        'OCA\\Deck\\Db\\Card::getColor' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Deck\\Service\\CardService::update',
            'by' => \OCA\Mcp\Modules\Deck\Cards\CardUpdateArguments::class,
            'elsewhere' => ['Modules/Mail/Integration/MailTagTarget.php' => 'OCA\\Mail\\Db\\Tag::getColor', 'Modules/Mail/Tags/MailTags.php' => 'OCA\\Mail\\Db\\Tag::getColor', 'Modules/Mail/Integration/MailTagGateway.php' => 'OCA\\Mail\\Db\\Tag::getColor', 'Modules/Deck/Presentation/DeckFormatter.php' => 'OCA\\Deck\\Db\\Board::getColor', 'Modules/Deck/Labels/LabelListing.php' => 'OCA\\Deck\\Db\\Label::getColor', 'Modules/Deck/Labels/NativeLabels.php' => 'OCA\\Deck\\Db\\Label::getColor'],
        ],
        // Up to Talk 23 Room::getLobbyState() opens a lobby whose timer has passed by itself.
        'OCA\\Talk\\Service\\RoomService::validateLobbyTimer' => [
            'missing' => ['31', '32', '33'],
            'fallback' => 'OCA\\Talk\\Room::getLobbyState',
            'by' => \OCA\Mcp\Modules\Talk\Access\ConversationResolver::class,
        ],
    ];

    /**
     * Method names the scanner pairs with a class that never receives them: the call is made on another object.
     *
     * @var array<string, string> "Class::method" => the call it really is
     */
    public const NAME_CLASHES = [
        'OC\\Files\\Node\\File::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Forms and Deck readers',
        'OC\\Files\\Node\\File::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in the Talk conversation reader',
        'OCA\\Files_Versions\\Versions\\VersionManager::__construct' => 'Only inspected as a resolved IVersionManager service; constructor calls belong to application classes.',
        'OCA\\Deck\\Db\\Card::setColor' => 'OCA\\Mail\\Db\\Tag::setColor, in Modules/Mail/Integration/MailTagGateway',
        'OCA\\Talk\\Room::getAttributes' => 'OCP\\Share\\IShare::getAttributes, in Modules/Files/Sharing/ShareAccess',
        'OCA\\Talk\\Manager::getConfig' => 'OCA\\Circles\\Model\\Circle::getConfig, in Modules/People/Circles/CirclesDirectory',
        'OCA\\Talk\\Manager::isConfig' => 'OCA\\Circles\\Model\\Circle::isConfig, in Modules/People/Circles/CirclesDirectory',
        'OCA\\Talk\\Service\\RoomService::getConfig' => 'OCA\\Circles\\Model\\Circle::getConfig, in Modules/People/Circles/CirclesDirectory',
        'OCA\\Talk\\Service\\RoomService::isConfig' => 'OCA\\Circles\\Model\\Circle::isConfig, in Modules/People/Circles/CirclesDirectory',
        'OCP\\IServerContainer::getConfig' => 'OCA\\Circles\\Model\\Circle::getConfig, in Modules/People/Circles/CirclesDirectory',
        'OCP\\Files\\File::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Modules/Deck/NativeCommentAccess',
        'OCP\\Files\\Folder::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Modules/Deck/NativeCommentAccess',
        'OCP\\Files\\FileInfo::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Modules/Deck/NativeCommentAccess',
        'OCP\\Files\\IRootFolder::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Modules/Deck/NativeCommentAccess',
        'OCP\\Files\\Node::getData' => 'OCP\\AppFramework\\Http\\DataResponse::getData, in Modules/Deck/NativeCommentAccess',
        'OCA\\Deck\\Db\\StackMapper::findByIds' => 'Mail MessageMapper::findByIds, in Modules/Mail/Integration/MailMessageGateway',
        'OCA\\Talk\\Service\\RoomService::setHasAttachments' => 'Mail SearchQuery::setHasAttachments, in Modules/Mail/Search/MailSearchCriteria',
        'OCA\\Deck\\Service\\PermissionService::getUserId' => 'OCA\\Circles\\Model\\Member::getUserId, in Modules/Deck/Recipients/DeckRecipientDirectory',
        'OCP\\Files\\Node::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in Modules/Talk/Reading/ConversationReader',
        'OCP\\Files\\File::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in Modules/Talk/Reading/ConversationReader',
        'OCP\\Files\\Folder::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in Modules/Talk/Reading/ConversationReader',
        'OCP\\Files\\FileInfo::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in Modules/Talk/Reading/ConversationReader',
        'OCP\\Files\\IRootFolder::getLastActivity' => 'OCA\\Talk\\Room::getLastActivity, in Modules/Talk/Reading/ConversationReader',
        'OCP\\Share\\IShare::getParent' => 'OCP\\Files\\Node::getParent, in Tools/Notes and Service/VisibilityGuard',
        'OCA\\DAV\\CalDAV\\CalDavBackend::unshare' => 'FilesPlanRenderer::unshare(), the app\'s own static method',
        'OCA\\DAV\\CardDAV\\PhotoCache::setLogger' => 'Sabre\\DAV\\Server::setLogger, in Platform/Dav/CardDav/EmbeddedCardDavServer',
        'OCA\\Talk\\Chat\\ChatManager::setLogger' => 'Sabre\\DAV\\Server::setLogger, in Platform/Dav/CardDav/EmbeddedCardDavServer',
        'OCA\\Talk\\Service\\RoomService::setLogger' => 'Sabre\\DAV\\Server::setLogger, in Platform/Dav/CardDav/EmbeddedCardDavServer',
        'OCA\\Deck\\Db\\Acl::getToken' => 'OCP\\Share\\IShare::getToken and OCA\\Talk\\Room::getToken, in Modules/Files/Sharing and Modules/Talk',
        'OCA\\Deck\\Db\\Acl::getCreatedAt' => 'OCA\\Deck\\Db\\Card::getCreatedAt, in Modules/Deck/Cards/CardStateReader',
        'OCA\\Deck\\Db\\Acl::setCreatedAt' => 'OCA\\ArbeitszeitCheck\\Db\\TimeEntry::setCreatedAt, in Modules/Check/WorkTimeCheck/Writing/WorkTimeCheckManualEntries',
        'OCP\\Files\\IRootFolder::removeListener' => 'Sabre\\DAV\\Server::removeListener, in Platform/Dav/CalDav/EmbeddedCalDavDispatcher',
        'OCP\\BackgroundJob\\TimedJob::execute' => 'calls target app tool capabilities; jobs implement run() and never call execute()',
        'OCP\\DB\\QueryBuilder\\IQueryBuilder::execute' => 'the app\'s own tools, in Modules/Calendar/CalendarModule and Modules/Calendar/Selftest/CalendarSelftestRunner',
    ];
}

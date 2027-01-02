// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Icon registry for filinq (ADR-077 semantic icon vocabulary).
//
// CnAppNav, CnIcon, CnIndexPage / CnDetailPage headers and empty states resolve
// an `icon` by PascalCase name through the registry that `registerIcons()`
// populates. A name that is not registered renders NO icon in the navigation —
// not a fallback glyph — so this file must cover every `icon` the manifests and
// register files name. Keep it in sync when you add a menu entry.
//
// Generated from the app's own manifests; every name is verified to exist in
// vue-material-design-icons.

import AccountCheck from 'vue-material-design-icons/AccountCheck.vue'
import AccountEdit from 'vue-material-design-icons/AccountEdit.vue'
import AccountRemove from 'vue-material-design-icons/AccountRemove.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import ArchiveArrowUpOutline from 'vue-material-design-icons/ArchiveArrowUpOutline.vue'
import BookAlphabet from 'vue-material-design-icons/BookAlphabet.vue'
import BookOpenVariant from 'vue-material-design-icons/BookOpenVariant.vue'
import BookOpenVariantOutline from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClock.vue'
import CalendarSync from 'vue-material-design-icons/CalendarSync.vue'
import CallSplit from 'vue-material-design-icons/CallSplit.vue'
import Cash from 'vue-material-design-icons/Cash.vue'
import CertificateOutline from 'vue-material-design-icons/CertificateOutline.vue'
import ChartBoxOutline from 'vue-material-design-icons/ChartBoxOutline.vue'
import ChatQuestionOutline from 'vue-material-design-icons/ChatQuestionOutline.vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import CheckDecagram from 'vue-material-design-icons/CheckDecagram.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import CloseCircleOutline from 'vue-material-design-icons/CloseCircleOutline.vue'
import CommentTextOutline from 'vue-material-design-icons/CommentTextOutline.vue'
import ContentDuplicate from 'vue-material-design-icons/ContentDuplicate.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import DeleteClock from 'vue-material-design-icons/DeleteClock.vue'
import Domain from 'vue-material-design-icons/Domain.vue'
import Download from 'vue-material-design-icons/Download.vue'
import EmailArrowRightOutline from 'vue-material-design-icons/EmailArrowRightOutline.vue'
import EmailMultipleOutline from 'vue-material-design-icons/EmailMultipleOutline.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import EyeOffOutline from 'vue-material-design-icons/EyeOffOutline.vue'
import FileCertificate from 'vue-material-design-icons/FileCertificate.vue'
import FileCheck from 'vue-material-design-icons/FileCheck.vue'
import FileCheckOutline from 'vue-material-design-icons/FileCheckOutline.vue'
import FileDocument from 'vue-material-design-icons/FileDocument.vue'
import FileDocumentArrowRight from 'vue-material-design-icons/FileDocumentArrowRight.vue'
import FileDocumentCheck from 'vue-material-design-icons/FileDocumentCheck.vue'
import FileDocumentMultipleOutline from 'vue-material-design-icons/FileDocumentMultipleOutline.vue'
import FileDocumentOutline from 'vue-material-design-icons/FileDocumentOutline.vue'
import FileEdit from 'vue-material-design-icons/FileEdit.vue'
import FileImportOutline from 'vue-material-design-icons/FileImportOutline.vue'
import FileLinkOutline from 'vue-material-design-icons/FileLinkOutline.vue'
import FileLock from 'vue-material-design-icons/FileLock.vue'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import FileReplaceOutline from 'vue-material-design-icons/FileReplaceOutline.vue'
import FileSendOutline from 'vue-material-design-icons/FileSendOutline.vue'
import FileSign from 'vue-material-design-icons/FileSign.vue'
import FolderAccount from 'vue-material-design-icons/FolderAccount.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import FolderZip from 'vue-material-design-icons/FolderZip.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import FormatPageBreak from 'vue-material-design-icons/FormatPageBreak.vue'
import FormTextbox from 'vue-material-design-icons/FormTextbox.vue'
import Gavel from 'vue-material-design-icons/Gavel.vue'
import History from 'vue-material-design-icons/History.vue'
import InboxArrowDown from 'vue-material-design-icons/InboxArrowDown.vue'
import LockOpenVariant from 'vue-material-design-icons/LockOpenVariant.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import MapMarkerPath from 'vue-material-design-icons/MapMarkerPath.vue'
import OfficeBuildingCog from 'vue-material-design-icons/OfficeBuildingCog.vue'
import Palette from 'vue-material-design-icons/Palette.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import PlayCircleOutline from 'vue-material-design-icons/PlayCircleOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Printer from 'vue-material-design-icons/Printer.vue'
import ProgressClock from 'vue-material-design-icons/ProgressClock.vue'
import Publish from 'vue-material-design-icons/Publish.vue'
import PublishOff from 'vue-material-design-icons/PublishOff.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import ScaleBalance from 'vue-material-design-icons/ScaleBalance.vue'
import Scanner from 'vue-material-design-icons/Scanner.vue'
import ShieldCheck from 'vue-material-design-icons/ShieldCheck.vue'
import ShieldCheckOutline from 'vue-material-design-icons/ShieldCheckOutline.vue'
import ShieldKeyOutline from 'vue-material-design-icons/ShieldKeyOutline.vue'
import ShieldLockOutline from 'vue-material-design-icons/ShieldLockOutline.vue'
import SignatureFreehand from 'vue-material-design-icons/SignatureFreehand.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import Stamper from 'vue-material-design-icons/Stamper.vue'
import StoreOutline from 'vue-material-design-icons/StoreOutline.vue'
import TagCheckOutline from 'vue-material-design-icons/TagCheckOutline.vue'
import TagMultiple from 'vue-material-design-icons/TagMultiple.vue'
import TagOutline from 'vue-material-design-icons/TagOutline.vue'
import TextBoxOutline from 'vue-material-design-icons/TextBoxOutline.vue'
import TextRecognition from 'vue-material-design-icons/TextRecognition.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'

export default {
	AccountCheck,
	AccountEdit,
	AccountRemove,
	AlertCircleOutline,
	BookAlphabet,
	CalendarClock,
	CommentTextOutline,
	ContentDuplicate,
	Delete,
	FormTextbox,
	LockOpenVariant,
	LockOutline,
	// Used by the `product` schema's rate card in the register. Unregistered,
	// it rendered as NOTHING — not a fallback glyph, just an empty cell where
	// the icon should be (ADR-077 rule 3).
	ArchiveArrowUpOutline,
	Cash,
	BookOpenVariant,
	BookOpenVariantOutline,
	CertificateOutline,
	ChartBoxOutline,
	ChatQuestionOutline,
	CheckCircleOutline,
	CheckDecagram,
	ClipboardCheckOutline,
	ClockOutline,
	CloseCircleOutline,
	Domain,
	EmailMultipleOutline,
	EmailArrowRightOutline,
	EmailOutline,
	EyeOffOutline,
	// The `documentFinalityRule` and `documentVersion` schemas in
	// lib/Settings/filinq_register.json. PR #1090 added both icons to the
	// register without adding them here, so both headers rendered with no icon
	// at all (rule 3 above).
	FileCertificate,
	CallSplit,
	FileCheckOutline,
	FileDocument,
	FileDocumentCheck,
	FileDocumentMultipleOutline,
	FileEdit,
	FilePdfBox,
	FileLinkOutline,
	FileLock,
	FileReplaceOutline,
	FileSign,
	FolderAccount,
	FolderOutline,
	FormatListBulleted,
	Gavel,
	CalendarSync,
	FolderZip,
	FormatPageBreak,
	History,
	Magnify,
	Scanner,
	InboxArrowDown,
	TagCheckOutline,
	// The office template upload and import entries (office-template-authoring).
	// The Download row action of the Print jobs page.
	Download,
	Upload,
	Stamper,
	MapMarkerPath,
	OfficeBuildingCog,
	Palette,
	PencilOutline,
	PlayCircleOutline,
	Plus,
	Printer,
	// The Batch operations menu entry (redaction-at-scale).
	ProgressClock,
	// The two publication-policy menu entries. Both pages existed and were
	// routable for months with no way in: an unregistered icon renders NOTHING
	// in the navigation (rule 3 above), so adding the menu entry without these
	// two lines would have put a nameless blank row where each entry belongs.
	Publish,
	// The Legal holds menu entry (e-discovery-legal-hold).
	ScaleBalance,
	PublishOff,
	Refresh,
	ShieldCheck,
	// The register's pseudonymMap and ocrResult schemas name these two.
	ShieldKeyOutline,
	TextBoxOutline,
	TextRecognition,
	ShieldLockOutline,
	SignatureFreehand,
	Sitemap,
	StoreOutline,
	TagMultiple,
	ViewDashboardOutline,
	// Named by schemas in lib/Settings/filinq_register.json; unregistered, each
	// rendered NO icon (rule 3 above, hydra gate-60).
	DeleteClock,
	FileCheck,
	FileDocumentArrowRight,
	FileDocumentOutline,
	FileImportOutline,
	FileSendOutline,
	ShieldCheckOutline,
	SourceBranch,
	TagOutline,
}

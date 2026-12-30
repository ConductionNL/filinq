/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/* eslint-disable no-console */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { stepUpHint } from '../../services/signerStepUp.js'

export const useSigningStore = defineStore('signing', {
	state: () => ({
		signingRequests: [],
		signingRequest: null,
		folderEntries: [],
		folderTotal: 0,
		auditTrail: [],
		verificationResult: null,
		loading: false,
		error: null,
		// The step-up hint of the last refused signature (signer-identity-rails).
		stepUp: null,
	}),
	getters: {
		pendingRequests: (state) =>
			state.signingRequests.filter((r) => r.status === 'PENDING'),
		completedRequests: (state) =>
			state.signingRequests.filter((r) => r.status === 'COMPLETED'),
	},
	actions: {
		/**
		 * Fetch all signing requests from the backend.
		 *
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async fetchSigningRequests() {
			this.loading = true
			this.error = null
			try {
				const response = await axios.get(
					generateUrl('/apps/filinq/api/signing/requests'),
				)
				this.signingRequests = response.data
			} catch (err) {
				console.error('Failed to fetch signing requests:', err)
				this.error = err.message
			} finally {
				this.loading = false
			}
		},
		/**
		 * Fetch a single signing request by ID.
		 *
		 * @param id
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async fetchSigningRequest(id) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.get(
					generateUrl(`/apps/filinq/api/signing/requests/${id}`),
				)
				this.signingRequest = response.data
				return response.data
			} catch (err) {
				console.error('Failed to fetch signing request:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Create a new signing request.
		 *
		 * @param data
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async createSigningRequest(data) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.post(
					generateUrl('/apps/filinq/api/signing/requests'),
					data,
				)
				this.signingRequests.push(response.data)
				return response.data
			} catch (err) {
				console.error('Failed to create signing request:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Sign a document for a given signer in a signing request.
		 *
		 * @param requestId
		 * @param signerId
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async signDocument(requestId, signerId) {
			this.loading = true
			this.error = null
			this.stepUp = null
			try {
				const response = await axios.post(
					generateUrl(
						`/apps/filinq/api/signing/requests/${requestId}/sign`,
					),
					{ signerId },
				)
				return response.data
			} catch (err) {
				console.error('Failed to sign document:', err)
				this.error = err.message
				this.stepUp = stepUpHint(err)
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Accept a document as an accept-only recipient, without signing it
		 * (signing-accept-only-recipient REQ-SAO-002).
		 *
		 * @param {string} requestId The signing request.
		 * @param {string} signerId The caller's recipient record.
		 * @return {Promise<object|null>} The updated recipient record, or null on failure.
		 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#4-screens
		 */
		async acceptDocument(requestId, signerId) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.post(
					generateUrl(
						`/apps/filinq/api/signing/requests/${requestId}/accept`,
					),
					{ signerId },
				)
				return response.data
			} catch (err) {
				console.error('Failed to accept the document:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Decline a signing request for a given signer with a reason.
		 *
		 * @param requestId
		 * @param signerId
		 * @param reason
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async declineRequest(requestId, signerId, reason) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.post(
					generateUrl(
						`/apps/filinq/api/signing/requests/${requestId}/decline`,
					),
					{ signerId, reason },
				)
				return response.data
			} catch (err) {
				console.error('Failed to decline signing request:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Withdraw a signing request. Only its creator may; a refusal carries
		 * the server's own message, which names the creator.
		 *
		 * @param {string} requestId The request id.
		 * @return {Promise<boolean>} True when the request was withdrawn.
		 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
		 */
		async cancelRequest(requestId) {
			this.loading = true
			this.error = null
			try {
				await axios.delete(
					generateUrl(`/apps/filinq/api/signing/requests/${requestId}`),
				)
				return true
			} catch (err) {
				console.error('Failed to cancel signing request:', err)
				this.error = err?.response?.data?.error || err.message
				return false
			} finally {
				this.loading = false
			}
		},
		/**
		 * Bulk-sign multiple signing requests at once.
		 *
		 * @param requestIds
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async bulkSign(requestIds) {
			this.loading = true
			try {
				const response = await axios.post(
					generateUrl('/apps/filinq/api/signing/bulk'),
					{ requestIds },
				)
				return response.data
			} catch (err) {
				console.error('Failed to bulk sign:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Read the signing folder: everything still waiting for your signature.
		 *
		 * The folder is a query, so it is asked again on every visit and
		 * never cached: a request cancelled elsewhere is gone the next time
		 * you look.
		 *
		 * @param {number} limit Page size.
		 * @param {number} offset Page offset.
		 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
		 */
		async fetchSigningFolder(limit = 50, offset = 0) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.get(
					generateUrl('/apps/filinq/api/signing/folder'),
					{ params: { limit, offset } },
				)
				this.folderEntries = response.data.entries ?? []
				this.folderTotal = response.data.total ?? 0
				return response.data
			} catch (err) {
				console.error('Failed to read the signing folder:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Sign a selection from the folder in one pass.
		 *
		 * @param {Array} requestIds The selected signing requests.
		 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
		 */
		async signFolderSelection(requestIds) {
			this.loading = true
			this.error = null
			try {
				const response = await axios.post(
					generateUrl('/apps/filinq/api/signing/folder/sign'),
					{ requestIds },
				)
				return response.data
			} catch (err) {
				console.error('Failed to sign the folder selection:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Verify the signatures embedded in a document file.
		 *
		 * @param fileId
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async verifyDocument(fileId) {
			this.loading = true
			try {
				const response = await axios.get(
					generateUrl(`/apps/filinq/api/signing/verify/${fileId}`),
				)
				this.verificationResult = response.data
				return response.data
			} catch (err) {
				console.error('Failed to verify document:', err)
				this.error = err.message
				return null
			} finally {
				this.loading = false
			}
		},
		/**
		 * Fetch the immutable audit trail for a signing request.
		 *
		 * @param requestId
		 * @spec openspec/changes/digital-signing-integration/tasks.md#8-1
		 */
		async fetchAuditTrail(requestId) {
			this.loading = true
			try {
				const response = await axios.get(
					generateUrl(
						`/apps/filinq/api/signing/requests/${requestId}/audit`,
					),
				)
				this.auditTrail = response.data
				return response.data
			} catch (err) {
				console.error('Failed to fetch audit trail:', err)
				this.error = err.message
				return []
			} finally {
				this.loading = false
			}
		},
	},
})

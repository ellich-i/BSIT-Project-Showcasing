import { useEffect, useRef, useState } from 'react'
import PasswordInput from '../components/PasswordInput'
import {
  UserRound,
  Camera,
  Mail,
  Lock,
  Save,
  Upload,
  CheckCircle,
  AlertCircle,
  KeyRound,
  GraduationCap,
  ShieldCheck,
} from 'lucide-react'
import AccountSettings from '../components/AccountSettings'

const API_BASE =
  import.meta.env.VITE_API_URL || 'http://localhost:5000'

const ORDINALS = ['', '1st', '2nd', '3rd', '4th']

async function apiRequest(path, options = {}) {
  const response = await fetch(`${API_BASE}/api/users${path}`, {
    credentials: 'include',
    ...options,
  })

  const contentType = response.headers.get('content-type') || ''
  const data = contentType.includes('application/json')
    ? await response.json()
    : {}

  if (!response.ok) {
    throw new Error(data.message || 'Something went wrong.')
  }

  return data
}

// Kinukuha ang info ng user na ipapakita sa profile
function pickProfile(user) {
  return {
    full_name: user?.full_name || '',
    email: user?.email || '',
    bio: user?.bio || '',
    role: user?.role || 'student',
    year_level: user?.year_level || null,
    section: user?.section || '',
    avatar_url: user?.avatar_url || null,
  }
}

// Maliit na row sa "Account details"
function InfoRow({ label, value }) {
  return (
    <div className="flex items-center justify-between gap-3 py-2.5 text-sm">
      <span className="text-stone-500 dark:text-stone-400">{label}</span>
      <span className="text-right font-bold">{value}</span>
    </div>
  )
}

export default function Settings({ user, onUserUpdated }) {
  const fileRef = useRef(null)

  const [profile, setProfile] = useState(pickProfile(user))

  const [avatarFile, setAvatarFile] = useState(null)
  const [avatarPreview, setAvatarPreview] = useState(null)

  const [password, setPassword] = useState({
    current_password: '',
    new_password: '',
    confirm_password: '',
  })

  const [saving, setSaving] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [changingPassword, setChangingPassword] = useState(false)

  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [passwordMessage, setPasswordMessage] = useState('')
  const [passwordError, setPasswordError] = useState('')

  useEffect(() => {
    setProfile(pickProfile(user))
  }, [user])

  useEffect(() => {
    return () => {
      if (avatarPreview) URL.revokeObjectURL(avatarPreview)
    }
  }, [avatarPreview])

  function updateProfile(e) {
    setProfile((previous) => ({
      ...previous,
      [e.target.name]: e.target.value,
    }))
  }

  function chooseAvatar(e) {
    const file = e.target.files?.[0]

    if (!file) return

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      setError('Please select a JPG, PNG, or WEBP image.')
      return
    }

    if (file.size > 2 * 1024 * 1024) {
      setError('Profile picture must be 2 MB or smaller.')
      return
    }

    setError('')
    setMessage('')
    setAvatarFile(file)
    setAvatarPreview(URL.createObjectURL(file))
  }

  async function saveProfile(e) {
    e.preventDefault()
    setSaving(true)
    setError('')
    setMessage('')

    try {
      const data = await apiRequest('/profile', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          full_name: profile.full_name,
          bio: profile.bio,
        }),
      })

      setProfile((previous) => ({
        ...previous,
        ...data.user,
      }))

      onUserUpdated?.(data.user)
      setMessage('Your profile has been updated successfully.')
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  async function uploadAvatar() {
    if (!avatarFile) {
      setError('Please choose an image first.')
      return
    }

    setUploading(true)
    setError('')
    setMessage('')

    try {
      const formData = new FormData()
      formData.append('avatar', avatarFile)

      // POST, not PUT: PHP cannot read a file upload that is sent with PUT.
      const data = await apiRequest('/avatar', {
        method: 'POST',
        body: formData,
      })

      setProfile((previous) => ({
        ...previous,
        ...data.user,
      }))

      onUserUpdated?.(data.user)

      setAvatarFile(null)
      setMessage('Profile picture updated successfully.')
    } catch (err) {
      setError(err.message)
    } finally {
      setUploading(false)
    }
  }

  async function changePassword(e) {
    e.preventDefault()

    setPasswordError('')
    setPasswordMessage('')

    if (password.new_password !== password.confirm_password) {
      setPasswordError('New passwords do not match.')
      return
    }

    if (password.new_password.length < 8) {
      setPasswordError('New password must contain at least 8 characters.')
      return
    }

    setChangingPassword(true)

    try {
      const data = await apiRequest('/password', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          current_password: password.current_password,
          new_password: password.new_password,
        }),
      })

      setPassword({
        current_password: '',
        new_password: '',
        confirm_password: '',
      })

      setPasswordMessage(data.message || 'Password changed successfully.')
    } catch (err) {
      setPasswordError(err.message)
    } finally {
      setChangingPassword(false)
    }
  }

  const avatarUrl =
    avatarPreview ||
    (profile.avatar_url ? `${API_BASE}${profile.avatar_url}` : null)

  // Student / Teacher / Admin
  const isStudent = profile.role === 'student'
  const roleLabel =
    profile.role === 'admin'
      ? 'Admin'
      : profile.role === 'teacher'
        ? 'Teacher'
        : 'Student'

  const yearLabel = profile.year_level
    ? `${ORDINALS[profile.year_level] || profile.year_level} Year`
    : null

  const RoleIcon = isStudent ? GraduationCap : ShieldCheck

  const inputStyle =
    'mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-sm outline-none transition focus:border-[#800000] focus:ring-2 focus:ring-[#800000]/10 dark:border-white/10 dark:bg-[#1f1414] dark:text-white'

  const card =
    'rounded-2xl border border-[#800000]/10 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#2b1717] sm:p-6'

  const primaryButton =
    'inline-flex items-center gap-2 rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#600000] disabled:opacity-50'

  return (
    <main className="min-h-screen bg-[#fffaf0] px-4 py-6 text-stone-900 dark:bg-[#180909] dark:text-white sm:px-6">
      <div className="mx-auto max-w-6xl">

        {/* Page Header */}
        <div className="mb-5">
          <p className="text-xs font-bold tracking-widest text-[#800000] dark:text-[#F5D76E]">
            PUP CALAUAN CAMPUS
          </p>

          <h1 className="mt-1 text-2xl font-black sm:text-3xl">
            Account Settings
          </h1>

          <p className="mt-1 text-sm text-stone-500 dark:text-stone-400">
            Manage your profile information and account security.
          </p>
        </div>

        {/* Notifications */}
        {message && (
          <div className="mb-4 flex items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-3 text-sm text-green-800">
            <CheckCircle size={18} />
            {message}
          </div>
        )}

        {error && (
          <div
            role="alert"
            className="mb-4 flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"
          >
            <AlertCircle size={18} />
            {error}
          </div>
        )}

        <div className="grid items-start gap-5 lg:grid-cols-[320px_1fr]">

          {/* ================= LEFT: PROFILE CARD ================= */}
          <section id="profile" className={card}>
            <div className="flex flex-col items-center text-center">
              <div className="grid h-24 w-24 place-items-center overflow-hidden rounded-full border-4 border-[#D4AF37] bg-[#800000] text-3xl font-bold text-white">
                {avatarUrl ? (
                  <img
                    src={avatarUrl}
                    alt="Profile picture"
                    className="h-full w-full object-cover"
                  />
                ) : (
                  profile.full_name?.charAt(0)?.toUpperCase() || 'U'
                )}
              </div>

              <h2 className="mt-3 text-lg font-extrabold">
                {profile.full_name}
              </h2>

              <p className="break-all text-sm text-stone-500">
                {profile.email}
              </p>

              {/* Role + Year level + Section badges */}
              <div className="mt-3 flex flex-wrap justify-center gap-2">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#800000] px-3 py-1 text-xs font-bold text-white">
                  <RoleIcon size={13} />
                  {roleLabel}
                </span>

                {isStudent && yearLabel && (
                  <span className="rounded-full bg-[#800000]/10 px-3 py-1 text-xs font-bold text-[#800000] dark:text-[#F5D76E]">
                    BSIT {yearLabel}
                  </span>
                )}

                {isStudent && profile.section && (
                  <span className="rounded-full bg-[#D4AF37]/20 px-3 py-1 text-xs font-bold text-[#7a5c00] dark:text-[#F5D76E]">
                    {profile.section}
                  </span>
                )}
              </div>

              <div className="mt-4 flex flex-wrap justify-center gap-2">
                <button
                  type="button"
                  onClick={() => fileRef.current?.click()}
                  className="inline-flex items-center gap-2 rounded-lg border border-[#800000] px-4 py-2 text-sm font-semibold text-[#800000] hover:bg-[#800000]/5 dark:border-[#F5D76E] dark:text-[#F5D76E]"
                >
                  <Camera size={16} />
                  Choose Picture
                </button>

                {avatarFile && (
                  <button
                    type="button"
                    onClick={uploadAvatar}
                    disabled={uploading}
                    className="inline-flex items-center gap-2 rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#600000] disabled:opacity-50"
                  >
                    <Upload size={16} />
                    {uploading ? 'Uploading...' : 'Upload Picture'}
                  </button>
                )}
              </div>

              <input
                ref={fileRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                onChange={chooseAvatar}
                className="hidden"
              />

              <p className="mt-2 text-xs text-stone-500">
                JPG, PNG, or WEBP. Maximum 2 MB.
              </p>
            </div>

            {/* Account details */}
            <div className="mt-5 divide-y divide-stone-200 border-t border-stone-200 pt-1 dark:divide-white/10 dark:border-white/10">
              <InfoRow label="Account ID" value={`#${user?.id || '—'}`} />
              <InfoRow label="Role" value={roleLabel} />

              {isStudent && (
                <>
                  <InfoRow
                    label="Year level"
                    value={yearLabel ? `BSIT ${yearLabel}` : 'Not set'}
                  />
                  <InfoRow
                    label="Section"
                    value={profile.section || 'Not set'}
                  />
                </>
              )}

              <InfoRow label="Campus" value="PUP Calauan" />
            </div>
          </section>

          {/* ================= RIGHT: FORMS ================= */}
          <div className="space-y-5">

            {/* Personal Information */}
            <section className={card}>
              <div className="mb-4 flex items-center gap-3">
                <UserRound
                  className="text-[#800000] dark:text-[#F5D76E]"
                  size={22}
                />

                <div>
                  <h2 className="text-lg font-extrabold">
                    Personal Information
                  </h2>
                  <p className="text-sm text-stone-500 dark:text-stone-400">
                    Update your name and introduction.
                  </p>
                </div>
              </div>

              <form onSubmit={saveProfile} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                  <label className="block text-sm font-semibold">
                    Full Name
                    <input
                      name="full_name"
                      value={profile.full_name}
                      onChange={updateProfile}
                      maxLength={150}
                      required
                      className={inputStyle}
                    />
                  </label>

                  <label className="block text-sm font-semibold">
                    Email Address
                    <div className="relative">
                      <input
                        type="email"
                        value={profile.email}
                        disabled
                        className={`${inputStyle} cursor-not-allowed bg-stone-100 pr-11 dark:bg-black/20`}
                      />

                      <Mail
                        className="absolute right-4 top-1/2 mt-0.5 -translate-y-1/2 text-stone-400"
                        size={18}
                      />
                    </div>
                  </label>
                </div>

                <label className="block text-sm font-semibold">
                  About Me / Bio
                  <textarea
                    name="bio"
                    value={profile.bio}
                    onChange={updateProfile}
                    maxLength={300}
                    rows={3}
                    placeholder="Tell the community something about yourself..."
                    className={inputStyle}
                  />

                  <span className="mt-1 block text-right text-xs font-normal text-stone-500">
                    {profile.bio.length}/300
                  </span>
                </label>

                <button type="submit" disabled={saving} className={primaryButton}>
                  <Save size={16} />
                  {saving ? 'Saving...' : 'Save Changes'}
                </button>
              </form>
            </section>

            {/* Change Password */}
            <section id="security" className={card}>
              <div className="mb-4 flex items-center gap-3">
                <Lock
                  className="text-[#800000] dark:text-[#F5D76E]"
                  size={22}
                />

                <div>
                  <h2 className="text-lg font-extrabold">Change Password</h2>
                  <p className="text-sm text-stone-500 dark:text-stone-400">
                    Keep your account secure with a strong password.
                  </p>
                </div>
              </div>

              {passwordMessage && (
                <p className="mb-4 rounded-xl bg-green-50 p-3 text-sm text-green-700">
                  {passwordMessage}
                </p>
              )}

              {passwordError && (
                <p
                  role="alert"
                  className="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700"
                >
                  {passwordError}
                </p>
              )}

              <form onSubmit={changePassword} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-3">
                  <label className="block text-sm font-semibold">
                    Current Password
                    <PasswordInput
                      
                      autoComplete="current-password"
                      required
                      value={password.current_password}
                      onChange={(e) =>
                        setPassword({
                          ...password,
                          current_password: e.target.value,
                        })
                      }
                      className={inputStyle}
                    />
                  </label>

                  <label className="block text-sm font-semibold">
                    New Password
                    <PasswordInput
                  
                      autoComplete="new-password"
                      minLength={8}
                      maxLength={72}
                      required
                      value={password.new_password}
                      onChange={(e) =>
                        setPassword({
                          ...password,
                          new_password: e.target.value,
                        })
                      }
                      className={inputStyle}
                    />
                  </label>

                  <label className="block text-sm font-semibold">
                    Confirm New Password
                   <PasswordInput
                    
                      autoComplete="new-password"
                      minLength={8}
                      maxLength={72}
                      required
                      value={password.confirm_password}
                      onChange={(e) =>
                        setPassword({
                          ...password,
                          confirm_password: e.target.value,
                        })
                      }
                      className={inputStyle}
                    />
                  </label>
                </div>

                <button
                  type="submit"
                  disabled={changingPassword}
                  className={primaryButton}
                >
                  <KeyRound size={16} />
                  {changingPassword ? 'Updating...' : 'Update Password'}
                </button>
              </form>
            </section>

            <AccountSettings user={user} onUserUpdated={onUserUpdated} />
          </div>
        </div>
      </div>
    </main>
  )
}
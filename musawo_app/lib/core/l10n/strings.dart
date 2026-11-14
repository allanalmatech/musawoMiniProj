/// All user-facing English text of the app, kept in one place so it can be
/// translated to Runyankore / Luganda later (move to ARB files with
/// flutter_localizations when translations are ready).
class S {
  S._();

  static const appName = 'Musawo';
  static const tagline = 'Connecting you to the doctor';

  // Common
  static const ok = 'OK';
  static const cancel = 'Cancel';
  static const retry = 'Try again';
  static const save = 'Save';
  static const close = 'Close';
  static const call = 'Call';
  static const directions = 'Directions';
  static const loading = 'Loading...';
  static const somethingWrong = 'Something went wrong. Please try again.';
  static const noInternet = 'No internet connection';
  static const offlineBanner = 'You are offline. Emergency reports can still be sent by SMS.';
  static const sessionExpired = 'Your session has ended. Please sign in again.';
  static const signOut = 'Sign out';
  static const profile = 'Profile';
  static const notifications = 'Notifications';
  static const markAllRead = 'Mark all as read';
  static const noNotifications = 'No notifications yet.';
  static const switchToStudent = 'Switch to student mode';
  static const switchToDoctor = 'Switch to clinician mode';

  // Auth
  static const signIn = 'Sign in';
  static const email = 'Email';
  static const password = 'Password';
  static const repeatPassword = 'Repeat password';
  static const fullName = 'Full name';
  static const phone = 'Phone number';
  static const forgotPassword = 'Forgot password?';
  static const createStudentAccount = 'Create a student account';
  static const signUpAsClinician = 'Sign up as a clinician';
  static const registerStudent = 'Student sign-up';
  static const registerDoctor = 'Clinician sign-up';
  static const regNo = 'Student registration number';
  static const emergencyContactName = 'Emergency contact name';
  static const emergencyContactPhone = 'Emergency contact phone';
  static const privacyTitle = 'Privacy notice';
  static const privacyNotice =
      'Musawo collects your name, phone number, location and the details of any emergency you report, '
      'only to get you medical help. Your report is shared only with the clinician who accepts it, '
      'their facility administrator and Musawo system administrators. It is kept for a limited time, '
      'then anonymised, in line with the Data Protection and Privacy Act, 2019 of Uganda. '
      'You can ask for your data to be corrected or deleted by contacting the Musawo administrators.';
  static const privacyConsent = 'I have read the privacy notice and agree that Musawo may process my data to get me help.';
  static const facility = 'Facility';
  static const cadre = 'Cadre';
  static const specialty = 'Specialty';
  static const licenceNumber = 'Practising licence number';
  static const licenceDocument = 'Licence document (optional)';
  static const chooseFile = 'Choose PDF or image';
  static const sendResetLink = 'Send reset link';
  static const resetSent = 'If that email is registered, a reset link has been sent. Open it on any device to choose a new password.';
  static const changePassword = 'Change password';
  static const currentPassword = 'Current password';
  static const newPassword = 'New password';
  static const mustChangePassword = 'Choose a new password to continue. This account uses a temporary password.';
  static const staffUseDashboard = 'This account is for facility or system administrators. Please use the Musawo web dashboard.';

  // Student
  static const reportEmergency = 'REPORT EMERGENCY';
  static const reportEmergencySub = 'Tap to get help now';
  static const whatHappened = 'What is the emergency?';
  static const quickQuestions = 'Quick questions';
  static const answerAll = 'Answer every question';
  static const yes = 'Yes';
  static const no = 'No';
  static const whoIsPatient = 'Who needs help?';
  static const me = 'Me';
  static const someoneElse = 'Someone else';
  static const describeOptional = 'Describe what is happening (optional)';
  static const yourLocation = 'Your location';
  static const locating = 'Finding your location...';
  static const locationManual = 'Tap the map to set the location';
  static const locationWhy = 'Musawo uses your location only to find the nearest facility and to guide the clinician to you.';
  static const locationDenied = 'Location is off. Tap the map to show where you are.';
  static const sendReport = 'Send report';
  static const sending = 'Sending...';
  static const sendBySms = 'Send report by SMS';
  static const smsNotConfigured = 'No SMS number is configured. Call the emergency number instead.';
  static const callCampus = 'Call campus emergency';
  static const callFacility = 'Call facility';
  static const next = 'Next';
  static const back = 'Back';
  static const caseTracking = 'Your case';
  static const caseHistory = 'My cases';
  static const noCases = 'You have not reported any emergency.';
  static const facilitiesMap = 'Facilities';
  static const listView = 'List';
  static const mapView = 'Map';
  static const allServices = 'All';
  static const availableNow = 'available now';
  static const onCall = 'on call';
  static const openNow = 'Open now';
  static const closedNow = 'Closed';
  static const findingHelp = 'Finding you help...';
  static const helpConfirmed = 'Help confirmed';
  static const unassignedTitle = 'Call for help now';
  static const unassignedBody = 'We could not reach a clinician. Call one of these numbers now.';
  static const cancelCase = 'Cancel report';
  static const cancelConfirm = 'Cancel this emergency report? Only do this if help is no longer needed.';
  static const criticalCallNow = 'This looks critical. Call now while we alert the clinicians.';

  // Doctor
  static const myStatus = 'My availability';
  static const available = 'Available';
  static const onCallStatus = 'On call';
  static const offDuty = 'Off duty';
  static const busy = 'Busy';
  static const unknown = 'Unknown';
  static const incomingCases = 'Incoming cases';
  static const noIncoming = 'No case is waiting for you.';
  static const activeCase = 'Active case';
  static const accept = 'ACCEPT';
  static const decline = 'Decline';
  static const declineReason = 'Reason for declining (optional)';
  static const respondWithin = 'Respond within';
  static const caseTaken = 'This case is no longer available.';
  static const updateStatus = 'Update status';
  static const notes = 'Notes';
  static const closeCase = 'Close case';
  static const shifts = 'Weekly shifts';
  static const addShift = 'Add shift';
  static const pendingVerificationTitle = 'Waiting for verification';
  static const pendingVerificationBody =
      'Your facility administrator must verify your practising licence before you can receive emergency cases. '
      'You will get a notification as soon as this is done.';
  static const rejectedTitle = 'Verification not approved';
  static const suspendedTitle = 'Account suspended';
  static const checkAgain = 'Check again';
  static const unknownStatusWarning = 'Your status is Unknown because Musawo did not hear from you for a while. Confirm your availability.';
}
